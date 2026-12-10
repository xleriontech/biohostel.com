import { promises as fs } from "node:fs";
import path from "node:path";
import { getCloudflareContext } from "@opennextjs/cloudflare";

// Capa de persistencia triple:
// - En Cloudflare Workers: D1 (tabla kv_store) + R2 (uploads)
// - En Node/cPanel: MariaDB (tabla kv_store vía DATABASE_URL) + disco local
// - En local (next dev): archivos JSON en .data/ + public/uploads/

type D1RunResult = { meta?: { changes?: number } };

type D1Binding = {
  prepare: (q: string) => {
    bind: (...args: unknown[]) => {
      first: <T>(col?: string) => Promise<T | null>;
      run: () => Promise<D1RunResult>;
    };
  };
};

type DbBinding = D1Binding;

// Adaptador MariaDB con la misma interfaz que D1. El driver se carga de forma
// dinámica para no incluirlo en el bundle de Cloudflare Workers.
let mysqlPool: import("mysql2/promise").Pool | null = null;

function mysqlSql(q: string): string {
  return q
    .replace(/INSERT\s+OR\s+REPLACE\s+INTO/gi, "REPLACE INTO")
    .replace(/ON CONFLICT\s*\([^)]*\)\s*DO NOTHING/gi, "ON DUPLICATE KEY UPDATE `k` = `k`");
}

async function getMysql(): Promise<DbBinding | null> {
  const url = getEnvVar("DATABASE_URL") || getEnvVar("MYSQL_URL");
  if (!url) return null;
  if (!mysqlPool) {
    const { createPool } = await import("mysql2/promise");
    mysqlPool = createPool({ uri: url, waitForConnections: true, connectionLimit: 5 });
  }
  const pool = mysqlPool;
  return {
    prepare(q: string) {
      const sql = mysqlSql(q);
      return {
        bind(...args: unknown[]) {
          return {
            async first<T>(col?: string): Promise<T | null> {
              const [rows] = await pool.query(sql, args);
              const row = (rows as Record<string, unknown>[])[0];
              if (!row) return null;
              const value = col ? row[col] : Object.values(row)[0];
              return (value ?? null) as T | null;
            },
            async run(): Promise<D1RunResult> {
              const [res] = await pool.execute(sql, args as never[]);
              return { meta: { changes: (res as { affectedRows?: number }).affectedRows ?? 0 } };
            },
          };
        },
      };
    },
  };
}

async function getDb(): Promise<DbBinding | null> {
  return isSelfHosted() ? getMysql() : getD1();
}

type R2Binding = {
  put: (key: string, value: Uint8Array, opts?: { httpMetadata?: { contentType?: string } }) => Promise<unknown>;
  get: (key: string) => Promise<{ body: ReadableStream; httpMetadata?: { contentType?: string } } | null>;
  delete: (key: string) => Promise<void>;
  list: (opts?: { prefix?: string }) => Promise<{ objects: { key: string }[] }>;
};

function cfEnv(): Record<string, unknown> {
  try {
    return (getCloudflareContext()?.env ?? {}) as Record<string, unknown>;
  } catch {
    return {};
  }
}

function getD1(): D1Binding | null {
  const db = cfEnv().DB as D1Binding | undefined;
  return db && typeof db.prepare === "function" ? db : null;
}

function getBucket(): R2Binding | null {
  // En modo self-hosted (DATABASE_URL) se usan archivos locales, aunque
  // initOpenNextCloudflareForDev exponga un R2 simulado en next start.
  if (isSelfHosted()) return null;
  const b = cfEnv().UPLOADS as R2Binding | undefined;
  return b && typeof b.put === "function" ? b : null;
}

// La presencia de DATABASE_URL indica despliegue Node/cPanel. En Cloudflare
// Workers no se define: se usan los bindings D1/R2 nativos.
function isSelfHosted(): boolean {
  return !!(getEnvVar("DATABASE_URL") || getEnvVar("MYSQL_URL"));
}

export function getEnvVar(key: string, fallback = ""): string {
  const v = cfEnv()[key];
  if (typeof v === "string" && v) return v;
  if (typeof process.env[key] === "string" && process.env[key]) return process.env[key] as string;
  return fallback;
}

const DIR = path.join(process.cwd(), ".data");
async function ensureDir() {
  await fs.mkdir(DIR, { recursive: true });
}

async function readLocal<T>(name: string, seed: () => T[]): Promise<T[]> {
  try {
    await ensureDir();
    const file = path.join(DIR, `${name}.json`);
    try {
      return JSON.parse(await fs.readFile(file, "utf8")) as T[];
    } catch {
      const initial = seed();
      await fs.writeFile(file, JSON.stringify(initial, null, 2)).catch(() => null);
      return initial;
    }
  } catch {
    return seed();
  }
}

async function writeLocal<T>(name: string, rows: T[]): Promise<void> {
  try {
    await ensureDir();
    await fs.writeFile(path.join(DIR, `${name}.json`), JSON.stringify(rows, null, 2));
  } catch {
    /* sin disco (Workers sin D1): la app sigue en modo lectura demo */
  }
}

export async function readTable<T>(name: string, seed: () => T[]): Promise<T[]> {
  const db = await getDb();
  if (db) {
    try {
      const val = await db.prepare("SELECT v FROM kv_store WHERE k = ?").bind(name).first<string>("v");
      if (typeof val === "string") return JSON.parse(val) as T[];
      const initial = seed();
      await db.prepare("INSERT OR REPLACE INTO kv_store (k, v) VALUES (?, ?)").bind(name, JSON.stringify(initial)).run();
      return initial;
    } catch {
      return readLocal(name, seed);
    }
  }
  return readLocal(name, seed);
}

export async function writeTable<T>(name: string, rows: T[]): Promise<void> {
  const db = await getDb();
  if (db) {
    try {
      await db.prepare("INSERT OR REPLACE INTO kv_store (k, v) VALUES (?, ?)").bind(name, JSON.stringify(rows)).run();
      return;
    } catch {
      return writeLocal(name, rows);
    }
  }
  return writeLocal(name, rows);
}

const localLocks = new Map<string, Promise<unknown>>();

async function updateLocal<T, R>(
  name: string,
  seed: () => T[],
  update: (rows: T[]) => { rows: T[]; result: R } | null,
): Promise<R | null> {
  const run = async (): Promise<R | null> => {
    const rows = await readLocal<T>(name, seed);
    const outcome = update(rows);
    if (!outcome) return null;
    await writeLocal(name, outcome.rows);
    return outcome.result;
  };
  const tail = localLocks.get(name) ?? Promise.resolve();
  const next = tail.then(run, run);
  localLocks.set(name, next.catch(() => undefined));
  return next;
}

// Actualización atómica read-modify-write. En D1 usa compare-and-swap sobre el
// JSON almacenado para que dos reservas simultáneas no se pisen.
export async function updateTable<T, R>(
  name: string,
  seed: () => T[],
  update: (rows: T[]) => { rows: T[]; result: R } | null,
): Promise<R | null> {
  const db = await getDb();
  if (!db) return updateLocal(name, seed, update);

  for (let attempt = 0; attempt < 5; attempt++) {
    try {
      let raw = await db.prepare("SELECT v FROM kv_store WHERE k = ?").bind(name).first<string>("v");
      if (typeof raw !== "string") {
        await db
          .prepare("INSERT INTO kv_store (k, v) VALUES (?, ?) ON CONFLICT(k) DO NOTHING")
          .bind(name, JSON.stringify(seed()))
          .run();
        raw = await db.prepare("SELECT v FROM kv_store WHERE k = ?").bind(name).first<string>("v");
        if (typeof raw !== "string") continue;
      }
      const rows = JSON.parse(raw) as T[];
      const outcome = update(rows);
      if (!outcome) return null;
      const nextRaw = JSON.stringify(outcome.rows);
      if (nextRaw === raw) return outcome.result;
      const res = await db
        .prepare("UPDATE kv_store SET v = ? WHERE k = ? AND v = ?")
        .bind(nextRaw, name, raw)
        .run();
      if ((res.meta?.changes ?? 0) === 1) return outcome.result;
    } catch {
      /* reintenta el ciclo completo */
    }
  }
  throw new Error("No se pudo completar la operación de forma atómica.");
}

export async function saveUpload(name: string, bytes: Uint8Array, mime: string): Promise<void> {
  const bucket = getBucket();
  if (bucket) {
    try {
      await bucket.put(`uploads/${name}`, bytes, { httpMetadata: { contentType: mime } });
      return;
    } catch {
      /* cae a local */
    }
  }
  await fs.mkdir(path.join(process.cwd(), "public", "uploads"), { recursive: true });
  await fs.writeFile(path.join(process.cwd(), "public", "uploads", name), bytes);
}

export async function readUpload(name: string): Promise<{ bytes: Uint8Array; mime: string } | null> {
  const bucket = getBucket();
  if (bucket) {
    try {
      const obj = await bucket.get(`uploads/${name}`);
      if (obj) {
        const buf = await new Response(obj.body).arrayBuffer();
        return { bytes: new Uint8Array(buf), mime: obj.httpMetadata?.contentType ?? "image/jpeg" };
      }
    } catch {
      /* cae a local */
    }
  }
  try {
    const bytes = new Uint8Array(await fs.readFile(path.join(process.cwd(), "public", "uploads", name)));
    return { bytes, mime: "image/jpeg" };
  } catch {
    return null;
  }
}

// Documentos privados (autorizaciones de subarriendo). Nunca se sirven por /api/files.
export async function savePrivateFile(name: string, bytes: Uint8Array, mime: string): Promise<void> {
  const bucket = getBucket();
  if (bucket) {
    try {
      await bucket.put(`private/${name}`, bytes, { httpMetadata: { contentType: mime } });
      return;
    } catch {
      /* cae a disco local */
    }
  }
  const dir = path.join(process.cwd(), ".data", "private");
  await fs.mkdir(dir, { recursive: true });
  await fs.writeFile(path.join(dir, name), bytes);
}

export async function readPrivateFile(name: string): Promise<{ bytes: Uint8Array; mime: string } | null> {
  const bucket = getBucket();
  if (bucket) {
    try {
      const obj = await bucket.get(`private/${name}`);
      if (obj) {
        const buf = await new Response(obj.body).arrayBuffer();
        return { bytes: new Uint8Array(buf), mime: obj.httpMetadata?.contentType ?? "application/octet-stream" };
      }
    } catch {
      /* cae a disco local */
    }
  }
  try {
    const bytes = new Uint8Array(await fs.readFile(path.join(process.cwd(), ".data", "private", name)));
    return { bytes, mime: "application/octet-stream" };
  } catch {
    return null;
  }
}

export async function deletePrivateFile(name: string): Promise<void> {
  const bucket = getBucket();
  if (bucket) {
    await bucket.delete(`private/${name}`).catch(() => null);
  }
  await fs.unlink(path.join(process.cwd(), ".data", "private", name)).catch(() => null);
}

export async function deleteUpload(name: string): Promise<void> {
  const bucket = getBucket();
  if (bucket) {
    await bucket.delete(`uploads/${name}`).catch(() => null);
  }
  await fs.unlink(path.join(process.cwd(), "public", "uploads", name)).catch(() => null);
}

export async function listUploads(): Promise<string[]> {
  const bucket = getBucket();
  if (bucket) {
    try {
      const r = await bucket.list({ prefix: "uploads/" }).catch(() => ({ objects: [] }));
      if (r.objects.length) return r.objects.map((o) => `/api/files/${o.key.replace(/^uploads\//, "")}`);
    } catch {
      /* cae a local */
    }
  }
  const dir = path.join(process.cwd(), "public", "uploads");
  const files = await fs.readdir(dir).catch(() => [] as string[]);
  return files.filter((f) => /\.(png|jpe?g|gif|webp)$/i.test(f)).map((f) => `/api/files/${f}`);
}
