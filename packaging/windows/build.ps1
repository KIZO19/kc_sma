$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$launcherSource = Join-Path $PSScriptRoot 'launcher.cs'
$installerSource = Join-Path $PSScriptRoot 'installer.cs'
$iconPath = Join-Path $PSScriptRoot 'kc.ico'
$outputDirectory = Join-Path $projectRoot 'dist'
$installerPath = Join-Path $outputDirectory 'KC_SMA Setup 1.0.0.exe'
$buildDirectory = Join-Path $env:TEMP ("kc-sma-build-{0}" -f [Guid]::NewGuid().ToString('N'))
$launcherPath = Join-Path $buildDirectory 'KC-SMA.exe'

$frameworkDirectory = if ([Environment]::Is64BitOperatingSystem) {
    Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319'
}
else {
    Join-Path $env:WINDIR 'Microsoft.NET\Framework\v4.0.30319'
}
$compiler = Join-Path $frameworkDirectory 'csc.exe'

if (-not (Test-Path -LiteralPath $compiler)) {
    throw ".NET Framework C# compiler is unavailable: $compiler"
}
if (-not (Test-Path -LiteralPath $iconPath)) {
    throw "Application icon was not found: $iconPath"
}

New-Item -ItemType Directory -Path $buildDirectory -Force | Out-Null
try {
    New-Item -ItemType Directory -Path $outputDirectory -Force | Out-Null
    & $compiler /nologo /target:winexe /platform:x64 "/win32icon:$iconPath" "/out:$launcherPath" /reference:System.Windows.Forms.dll $launcherSource
    if ($LASTEXITCODE -ne 0) {
        throw "Desktop app compilation failed with exit code $LASTEXITCODE."
    }
    if (-not (Test-Path -LiteralPath $launcherPath)) {
        throw "The expected desktop app was not generated: $launcherPath"
    }

    & $compiler /nologo /target:winexe "/win32icon:$iconPath" "/out:$installerPath" `
        /reference:System.Windows.Forms.dll `
        /reference:System.Drawing.dll `
        "/resource:$launcherPath,KC-SMA.exe" `
        "/resource:$iconPath,kc.ico" `
        $installerSource
    if ($LASTEXITCODE -ne 0) {
        throw "Installer compilation failed with exit code $LASTEXITCODE."
    }
    if (-not (Test-Path -LiteralPath $installerPath)) {
        throw "The expected setup executable was not generated: $installerPath"
    }

    Write-Output "Installer generated: $installerPath"
}
finally {
    if (Test-Path -LiteralPath $buildDirectory) {
        Remove-Item -LiteralPath $buildDirectory -Recurse -Force
    }
}
