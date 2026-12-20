@echo off
chcp 65001 > nul
setlocal
set "PUSHED="
set "REPO_DIR="
set "branch="
set "timestamp="

pushd "%~dp0"
if errorlevel 1 (
    echo ❌ Impossible d'ouvrir le dossier du dépôt.
    set "result=1"
    goto finish
)
set "PUSHED=1"
set "REPO_DIR=%CD%"

echo 🚀 Lancement de la sauvegarde automatique Git...

powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$lock = Join-Path $env:REPO_DIR '.git\index.lock'; if (Test-Path -LiteralPath $lock) { $file = Get-Item -LiteralPath $lock; if ($file.LastWriteTime -gt (Get-Date).AddMinutes(-10)) { Write-Error 'Le verrou Git est récent; il peut appartenir à une opération en cours. Relancez le script plus tard.'; exit 1 }; Remove-Item -LiteralPath $lock -Force; Write-Host 'Verrou Git périmé supprimé.' }"
if errorlevel 1 (
    set "result=1"
    goto finish
)

git add -A
if errorlevel 1 (
    echo ❌ git add a échoué.
    set "result=1"
    goto finish
)

git diff --cached --quiet
if %errorlevel%==0 (
    echo ℹ️ Aucun changement à committer.
    set "result=0"
    goto finish
)
if %errorlevel% GTR 1 (
    echo ❌ Impossible de vérifier les changements préparés.
    set "result=1"
    goto finish
)

for /f "delims=" %%i in ('powershell.exe -NoProfile -Command "Get-Date -Format yyyy-MM-dd_HH-mm-ss"') do set "timestamp=%%i"
git commit -m "Sauvegarde automatique %timestamp%"
if errorlevel 1 (
    echo ❌ Le commit a échoué. Vérifiez la configuration Git et les hooks.
    set "result=1"
    goto finish
)

for /f "delims=" %%b in ('git branch --show-current') do set "branch=%%b"
if not defined branch (
    echo ❌ Impossible de déterminer la branche courante.
    set "result=1"
    goto finish
)

git push origin "%branch%"
if errorlevel 1 (
    echo ❌ Le commit est créé localement, mais git push a échoué.
    set "result=1"
    goto finish
)

echo ✅ Commit et sauvegarde distante terminés avec succès.
set "result=0"

:finish
if defined PUSHED popd
if not defined result set "result=1"
pause
endlocal & exit /b %result%
