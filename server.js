/* eslint-disable @typescript-eslint/no-require-imports */
// Entrypoint para hosting Node/cPanel (Setup Node.js App).
// cPanel asigna un puerto en process.env.PORT y gestiona el proceso hijo.
// En Cloudflare este archivo no se usa: se despliega .open-next/worker.js.
const { spawn } = require("node:child_process");

const port = Number(process.env.PORT || 3000);
const nextBin = require.resolve("next/dist/bin/next");

const child = spawn(process.execPath, [nextBin, "start", "-H", "0.0.0.0", "-p", String(port)], {
  cwd: __dirname,
  stdio: "inherit",
  env: { ...process.env, NODE_ENV: process.env.NODE_ENV || "production" },
});

function forward(signal) {
  child.kill(signal);
}

process.on("SIGTERM", () => forward("SIGTERM"));
process.on("SIGINT", () => forward("SIGINT"));

child.on("exit", (code, signal) => {
  process.exit(code ?? (signal ? 1 : 0));
});

child.on("error", (err) => {
  console.error("No se pudo iniciar Next.js:", err);
  process.exit(1);
});
