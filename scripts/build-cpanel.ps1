# Build para cPanel: https://tropicalbiohostel.com/biohostels
# Genera build/biohostels/ (carpeta lista para public_html/biohostels) y build/biohostels-cpanel.zip
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$dest = Join-Path $root 'build/biohostels'
$zip = Join-Path $root 'build/biohostels-cpanel.zip'

if (Test-Path $dest) { Remove-Item $dest -Recurse -Force }
New-Item -ItemType Directory -Force (Join-Path $dest 'assets'), (Join-Path $dest 'data'), (Join-Path $dest 'src') | Out-Null

# index.php aplanado: los require apuntan a ./src dentro de la misma carpeta
# OJO: leer/escribir siempre como UTF-8 explicito (Get-Content en PS 5.1 asume ANSI
# y corrompe los acentos/emoji al reescribir: mojibake del tipo "AÃ±o").
$enc = New-Object System.Text.UTF8Encoding($false)
$index = [IO.File]::ReadAllText((Join-Path $root 'php-app/public/index.php'), $enc)
$index = $index.Replace("dirname(__DIR__) . '/src/", "__DIR__ . '/src/")
[IO.File]::WriteAllText((Join-Path $dest 'index.php'), $index, $enc)

Copy-Item (Join-Path $root 'php-app/public/.htaccess') $dest
Copy-Item (Join-Path $root 'php-app/public/assets/*') (Join-Path $dest 'assets') -Recurse
Copy-Item (Join-Path $root 'php-app/src/*') (Join-Path $dest 'src') -Recurse
Copy-Item (Join-Path $root 'php-app/data/catalog.json') (Join-Path $dest 'data/catalog.json')
Copy-Item (Join-Path $root 'deploy/cpanel/kv_store.sql') $dest

# Defensa extra: nada web bajo src/ ni data/
Set-Content (Join-Path $dest 'src/.htaccess') "Require all denied`n" -Encoding Ascii
Set-Content (Join-Path $dest 'data/.htaccess') "Require all denied`n" -Encoding Ascii

$install = @'
INSTALACION — Biohostels PHP en cPanel (https://tropicalbiohostel.com/biohostels)

1. En cPanel > Administrador de archivos, entra en public_html/biohostels/
   (crea la carpeta si no existe) y descomprime biohostels-cpanel.zip AHI,
   de modo que index.php quede en public_html/biohostels/index.php.

2. Base de datos MariaDB: tropica5_tropical_db (ya creada) con su tabla
   kv_store importada (kv_store.sql incluido). El usuario de esa BD debe
   tener TODOS los privilegios sobre ella.

3. Edita src/config.local.php: descomenta database_url con
   mysql://tropica5_USUARIO:CLAVE@127.0.0.1:3306/tropica5_tropical_db
   (sustituye USUARIO y CLAVE por los de tu BD; codifica @ # : en la clave como %40 %23 %3A si los contiene)
   y cambia admin_setup_key. (Alternativa: SetEnv en .htaccess.)

4. Permisos de escritura en data/ (755 o 775). Requisitos: PHP 8.0+,
   mod_rewrite y, recomendado, pdo_mysql (sin el, la app usa los JSON de data/).

5. Verifica: https://tropicalbiohostel.com/biohostels/api/diag
   Debe mostrar database: mysql (o json-files si aun no configuras la BD).

6. Primer administrador: abre /biohostels/admin y usa tu admin_setup_key.

Notas:
- No definas DATABASE_URL con el prefijo en las URLs internas: ya se resuelven
  con <base href="/biohostels/">.
- Los pagos Wompi y el correo Resend son opcionales (config.local.php).
  Sin ellos, las reservas se confirman con pago manual y el correo sale por sendmail.
'@
[IO.File]::WriteAllText((Join-Path $dest 'INSTALACION.md'), $install, $enc)

if (Test-Path $zip) { Remove-Item $zip -Force }
Compress-Archive -Path (Join-Path $dest '*') -DestinationPath $zip -CompressionLevel Optimal

Write-Host "Build listo:"
Write-Host "  Carpeta: $dest"
Write-Host "  ZIP:     $zip ($([Math]::Round((Get-Item $zip).Length/1KB)) KB)"
Get-ChildItem $dest -Recurse -File | ForEach-Object { $_.FullName.Substring($dest.Length + 1) }
