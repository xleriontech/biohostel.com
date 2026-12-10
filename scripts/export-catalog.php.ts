// Genera php-app/data/catalog.json a partir del catálogo TypeScript.
// Uso: node node_modules/tsx/dist/cli.mjs scripts/export-catalog.php.ts
import { mkdirSync, writeFileSync } from "node:fs";
import { ADS, LISTINGS, PAQUETES, PLANS, SPONSORS } from "../src/lib/data";

mkdirSync("php-app/data", { recursive: true });
writeFileSync(
  "php-app/data/catalog.json",
  JSON.stringify({ listings: LISTINGS, plans: PLANS, ads: ADS, sponsors: SPONSORS, packages: PAQUETES }, null, 2),
  "utf8",
);
console.log(`Exportados ${LISTINGS.length} alojamientos a php-app/data/catalog.json`);
