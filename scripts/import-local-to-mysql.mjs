// Importa los JSON de .data/ (modo desarrollo) a la tabla kv_store de MariaDB.
// Uso: DATABASE_URL='mysql://user:pass@host:3306/db' npm run db:import-local
import { readdir, readFile } from "node:fs/promises";
import path from "node:path";
import { config } from "dotenv";
import mysql from "mysql2/promise";

config({ path: ".env.local" });

const url = process.env.DATABASE_URL || process.env.MYSQL_URL;
if (!url) {
  console.error("Falta DATABASE_URL (o MYSQL_URL).");
  process.exit(1);
}

const dir = path.join(process.cwd(), ".data");
let files;
try {
  files = (await readdir(dir)).filter((f) => f.endsWith(".json"));
} catch {
  console.error(`No se encontró ${dir}`);
  process.exit(1);
}

const conn = await mysql.createConnection({ uri: url });
try {
  for (const file of files) {
    const raw = await readFile(path.join(dir, file), "utf8");
    JSON.parse(raw); // valida antes de escribir
    const key = file.slice(0, -5);
    await conn.execute(
      "INSERT INTO kv_store (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)",
      [key, raw],
    );
    console.log(`Importado ${key} (${raw.length} bytes)`);
  }
  console.log(`Listo: ${files.length} tablas importadas.`);
} finally {
  await conn.end();
}
