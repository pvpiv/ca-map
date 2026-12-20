# Rebuilds ca-map.zip from the ca-map/ plugin folder. Run from this folder: .\build-zip.ps1
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
if (Test-Path ca-map.zip) { Remove-Item ca-map.zip }
Compress-Archive -Path ca-map -DestinationPath ca-map.zip
Write-Host "Built ca-map.zip ($((Get-Item ca-map.zip).Length) bytes)"
