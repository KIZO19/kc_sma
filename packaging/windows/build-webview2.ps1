$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$iconPath = Join-Path $PSScriptRoot 'kc.ico'
$sourcePath = Join-Path $PSScriptRoot 'webview2-launcher.cs'
$outputDirectory = Join-Path $projectRoot 'dist'
$outputPath = Join-Path $outputDirectory 'kc_sma.exe'
$webView2Version = '1.0.4370.26'
$buildDirectory = Join-Path $env:TEMP ("kc-sma-webview2-build-{0}" -f [Guid]::NewGuid().ToString('N'))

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
if (-not (Test-Path -LiteralPath $sourcePath)) {
    throw "Application source was not found: $sourcePath"
}

$packagePath = Join-Path $buildDirectory 'webview2.zip'
$packageDirectory = Join-Path $buildDirectory 'package'

New-Item -ItemType Directory -Path $buildDirectory -Force | Out-Null
try {
    $packageUrl = "https://api.nuget.org/v3-flatcontainer/microsoft.web.webview2/$webView2Version/microsoft.web.webview2.$webView2Version.nupkg"
    Invoke-WebRequest -Uri $packageUrl -OutFile $packagePath -UseBasicParsing
    Expand-Archive -LiteralPath $packagePath -DestinationPath $packageDirectory

    $frameworkLibraries = Join-Path $packageDirectory 'lib\net462'
    $coreAssembly = Join-Path $frameworkLibraries 'Microsoft.Web.WebView2.Core.dll'
    $winFormsAssembly = Join-Path $frameworkLibraries 'Microsoft.Web.WebView2.WinForms.dll'
    $nativeX64 = Join-Path $packageDirectory 'runtimes\win-x64\native\WebView2Loader.dll'
    $nativeX86 = Join-Path $packageDirectory 'runtimes\win-x86\native\WebView2Loader.dll'

    foreach ($requiredFile in @($coreAssembly, $winFormsAssembly, $nativeX64, $nativeX86)) {
        if (-not (Test-Path -LiteralPath $requiredFile)) {
            throw "A required WebView2 SDK file is missing: $requiredFile"
        }
    }

    New-Item -ItemType Directory -Path $outputDirectory -Force | Out-Null
    & $compiler /nologo /target:winexe /platform:anycpu "/win32icon:$iconPath" "/out:$outputPath" `
        /reference:System.Windows.Forms.dll `
        /reference:System.Drawing.dll `
        "/reference:$coreAssembly" `
        "/reference:$winFormsAssembly" `
        "/resource:$coreAssembly,WebView2Support.Microsoft.Web.WebView2.Core.dll" `
        "/resource:$winFormsAssembly,WebView2Support.Microsoft.Web.WebView2.WinForms.dll" `
        "/resource:$nativeX64,WebView2Support.WebView2Loader.x64.dll" `
        "/resource:$nativeX86,WebView2Support.WebView2Loader.x86.dll" `
        $sourcePath
    if ($LASTEXITCODE -ne 0) {
        throw "KC_SMA compilation failed with exit code $LASTEXITCODE."
    }
    if (-not (Test-Path -LiteralPath $outputPath)) {
        throw "The expected application was not generated: $outputPath"
    }

    Write-Output "Application generated: $outputPath"
}
finally {
    if (Test-Path -LiteralPath $buildDirectory) {
        Remove-Item -LiteralPath $buildDirectory -Recurse -Force
    }
}
