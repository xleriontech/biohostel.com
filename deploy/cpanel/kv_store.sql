-- Persistencia para el modo Node/cPanel (alternativa a D1 en Cloudflare).
-- Importar en la base de datos MariaDB creada en cPanel.
-- La columna v usa collation binaria para que el compare-and-swap sea exacto.

CREATE TABLE IF NOT EXISTS kv_store (
  k VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  v LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  PRIMARY KEY (k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
