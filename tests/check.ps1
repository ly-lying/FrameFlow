$ErrorActionPreference = 'Stop'
Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    $php = if ($env:PHP_BIN) { $env:PHP_BIN } elseif (Test-Path 'D:\php\php.exe') { 'D:\php\php.exe' } else { 'php' }
    $files = @(Get-ChildItem backend -Recurse -File -Filter '*.php')
    foreach ($file in $files) {
        & $php -l $file.FullName | Out-Null
        if ($LASTEXITCODE -ne 0) { throw "PHP syntax check failed: $($file.FullName)" }
    }
    Write-Output "PHP syntax OK ($($files.Count) files)"
    node --test --test-reporter=spec tests/regression.test.mjs
    if ($LASTEXITCODE -ne 0) { throw 'API regression failed' }
    npm.cmd --prefix frontend run build
    if ($LASTEXITCODE -ne 0) { throw 'TypeScript or Vite build failed' }
} finally {
    Pop-Location
}
