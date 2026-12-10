#Requires -Version 5.1
<#
.SYNOPSIS
  Install dist/jisento-migration.zip into a clean Docker WordPress and run Plugin Check + php -l.
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet('7.4', '8.3')]
    [string]$PhpVersion,

    [string]$ZipPath = '',
    [string]$OutDir = ''
)

$ErrorActionPreference = 'Continue'
$Root = Split-Path -Parent $PSScriptRoot
if (-not (Test-Path (Join-Path $Root 'jisento-migration.php'))) {
    throw "Plugin root not found from $PSScriptRoot"
}
if (-not $ZipPath) { $ZipPath = Join-Path $Root 'dist\jisento-migration.zip' }
if (-not $OutDir) { $OutDir = Join-Path $Root 'tests\plugin-check-out' }
New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
if (-not (Test-Path -LiteralPath $ZipPath)) { throw "Missing zip: $ZipPath" }

$tag = $PhpVersion.Replace('.', '')
$net = "jisento-pc-$tag"
$dbName = "jisento-pc-db-$tag"
$vol = "jisento-pc-vol-$tag"
$cliImage = "wordpress:cli-php$PhpVersion"
$zipHost = (Resolve-Path -LiteralPath $ZipPath).Path

function Assert-DockerOk([string]$label) {
    if ($LASTEXITCODE -ne 0) { throw "$label => $LASTEXITCODE" }
}

function Wp {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]]$WpArgs)
    $all = @(
        'run', '--rm', '--network', $net,
        '-v', "${vol}:/var/www/html",
        '-e', "WORDPRESS_DB_HOST=$dbName",
        '-e', 'WORDPRESS_DB_USER=wordpress',
        '-e', 'WORDPRESS_DB_PASSWORD=wordpress',
        '-e', 'WORDPRESS_DB_NAME=wordpress',
        '-e', 'WP_CLI_CACHE_DIR=/tmp/wp-cli-cache',
        '--user', '33:33',
        '--entrypoint', 'php',
        $cliImage,
        '-d', 'memory_limit=512M',
        '/usr/local/bin/wp'
    ) + $WpArgs
    & docker @all
    Assert-DockerOk ("wp " + ($WpArgs -join ' '))
}

Write-Host "=== Plugin Check Docker PHP $PhpVersion ==="
docker rm -f $dbName 2>$null | Out-Null
docker volume rm $vol 2>$null | Out-Null
docker network rm $net 2>$null | Out-Null
$global:LASTEXITCODE = 0

Write-Host "Pulling images..."
docker pull $cliImage; Assert-DockerOk "pull $cliImage"
docker pull mysql:8.0; Assert-DockerOk 'pull mysql:8.0'

docker network create $net; Assert-DockerOk 'network create'
docker volume create $vol; Assert-DockerOk 'volume create'
docker run -d --name $dbName --network $net `
    -e MYSQL_ROOT_PASSWORD=root `
    -e MYSQL_DATABASE=wordpress `
    -e MYSQL_USER=wordpress `
    -e MYSQL_PASSWORD=wordpress `
    mysql:8.0 | Out-Null
Assert-DockerOk 'mysql run'

$ready = $false
for ($i = 0; $i -lt 90; $i++) {
    docker exec $dbName mysqladmin ping --host=127.0.0.1 -uroot -proot --silent 2>$null | Out-Null
    if ($LASTEXITCODE -eq 0) { $ready = $true; break }
    Start-Sleep -Seconds 2
}
if (-not $ready) { throw "MySQL not ready ($PhpVersion)" }
Write-Host "MySQL ready"

# Fresh WordPress via WP-CLI (latest core)
Wp core download --force
Wp config create --dbname=wordpress --dbuser=wordpress --dbpass=wordpress --dbhost=$dbName --skip-check
Wp core install --url=http://jisento.local --title=JisentoPC --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
$wpVer = & docker run --rm --network $net -v "${vol}:/var/www/html" -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache --user 33:33 --entrypoint php $cliImage -d memory_limit=512M /usr/local/bin/wp core version
Write-Host "WordPress version: $wpVer"

Write-Host "Installing release zip..."
$installSh = @'
set -e
rm -rf /var/www/html/wp-content/plugins/jisento-migration
mkdir -p /tmp/jisento-extract /tmp/wp-cli-cache
php -r "
\$z = new ZipArchive();
if (true !== \$z->open('/tmp/jisento-migration.zip')) { fwrite(STDERR, 'zip open failed\n'); exit(1); }
\$z->extractTo('/tmp/jisento-extract');
\$z->close();
"
if [ ! -f /tmp/jisento-extract/jisento-migration/jisento-migration.php ]; then
  echo "Unexpected zip layout:" >&2
  find /tmp/jisento-extract -maxdepth 4 \( -type f -o -type d \) | head -n 40 >&2
  exit 1
fi
mv /tmp/jisento-extract/jisento-migration /var/www/html/wp-content/plugins/jisento-migration
php -d memory_limit=512M /usr/local/bin/wp --path=/var/www/html plugin activate jisento-migration
test -f /var/www/html/wp-content/plugins/jisento-migration/jisento-migration.php
echo INSTALL_OK
exit 0
'@
$installSh = $installSh -replace "`r`n", "`n"
$installOut = $installSh | docker run --rm -i --network $net `
    -v "${vol}:/var/www/html" `
    -v "${zipHost}:/tmp/jisento-migration.zip:ro" `
    -e "WORDPRESS_DB_HOST=$dbName" `
    -e WORDPRESS_DB_USER=wordpress `
    -e WORDPRESS_DB_PASSWORD=wordpress `
    -e WORDPRESS_DB_NAME=wordpress `
    -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache `
    -w /var/www/html `
    --user 33:33 `
    --entrypoint sh `
    $cliImage -s 2>&1
$installOut | ForEach-Object { Write-Host $_ }
if (($installOut -join "`n") -notmatch 'INSTALL_OK') {
    throw 'install jisento-migration.zip failed'
}
Write-Host 'Release zip installed and activated'

Wp plugin install https://downloads.wordpress.org/plugin/plugin-check.latest-stable.zip --force --activate

$jsonFile = Join-Path $OutDir "release-docker-php$tag.json"
$errFile = Join-Path $OutDir "release-docker-php$tag.err"
$lintFile = Join-Path $OutDir "release-docker-php$tag-lint.txt"

Write-Host "Listing every Plugin Check category and check..."
$checksFile = Join-Path $OutDir "release-docker-php$tag-checks.json"
& docker run --rm --network $net `
    -v "${vol}:/var/www/html" `
    -e "WORDPRESS_DB_HOST=$dbName" `
    -e WORDPRESS_DB_USER=wordpress `
    -e WORDPRESS_DB_PASSWORD=wordpress `
    -e WORDPRESS_DB_NAME=wordpress `
    -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache `
    --user 33:33 `
    --entrypoint php `
    $cliImage -d memory_limit=512M /usr/local/bin/wp plugin list-checks --format=json --include-experimental `
    | Set-Content -Encoding utf8 $checksFile

Write-Host "Running Plugin Check (all categories; experimental included)..."
$pc = & docker run --rm --network $net `
    -v "${vol}:/var/www/html" `
    -e "WORDPRESS_DB_HOST=$dbName" `
    -e WORDPRESS_DB_USER=wordpress `
    -e WORDPRESS_DB_PASSWORD=wordpress `
    -e WORDPRESS_DB_NAME=wordpress `
    -e WP_CLI_CACHE_DIR=/tmp/wp-cli-cache `
    --user 33:33 `
    --entrypoint php `
    $cliImage -d memory_limit=512M /usr/local/bin/wp plugin check jisento-migration --format=json --include-experimental 2> $errFile
$pcExit = $LASTEXITCODE
if ($null -eq $pc) { $pc = @() }
$pc | Set-Content -Encoding utf8 $jsonFile
Write-Host "Plugin Check PHP $PhpVersion exit=$pcExit -> $jsonFile (bytes=$((Get-Item $jsonFile).Length))"

Write-Host "Running php -l..."
$lintSh = Join-Path $env:TEMP "jisento-php-l-$tag.sh"
@'
#!/bin/sh
root=/var/www/html/wp-content/plugins/jisento-migration
find "$root" -type f -name '*.php' > /tmp/jisento-php-files
ok=0
fail=0
while IFS= read -r f; do
  if php -l "$f"; then
    ok=$((ok + 1))
  else
    echo "FAIL:$f"
    fail=$((fail + 1))
  fi
done < /tmp/jisento-php-files
echo "SUMMARY ok=$ok fail=$fail"
'@ | Set-Content -Encoding ascii -NoNewline $lintSh
# Keep the shell script LF-only so BusyBox sh can parse it.
[IO.File]::WriteAllText($lintSh, ((Get-Content -Raw $lintSh) -replace "`r`n","`n" -replace "`r","`n"))
& docker run --rm -v "${vol}:/var/www/html" -v "${lintSh}:/tmp/jisento-php-l.sh:ro" --entrypoint sh $cliImage /tmp/jisento-php-l.sh 2>&1 | Set-Content -Encoding utf8 $lintFile
$fail = @(Select-String -Path $lintFile -Pattern 'Parse error|Errors parsing|FAIL:')
$ok = @(Select-String -Path $lintFile -Pattern 'No syntax errors detected')
Write-Host ("php -l PHP {0}: {1} ok, {2} fail -> {3}" -f $PhpVersion, $ok.Count, $fail.Count, $lintFile)
if ($ok.Count -lt 1) { throw "php -l found no PHP files on PHP $PhpVersion" }
if ($fail.Count -gt 0) {
    $fail | ForEach-Object { Write-Host $_.Line }
    throw "php -l failed on PHP $PhpVersion"
}

Write-Host "Done PHP $PhpVersion"
