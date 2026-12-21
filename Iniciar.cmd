@echo off
setlocal
cd /d "%~dp0"
where php.exe >nul 2>&1
if errorlevel 1 (
  echo O Demandas precisa do PHP 8.1 ou superior.
  choice /C SN /M "Instalar PHP 8.4 pelo WinGet agora?"
  if errorlevel 2 exit /b 1
  winget install --exact --id PHP.PHP.8.4 --source winget
  if errorlevel 1 goto falha
  echo Feche esta janela e abra Iniciar.cmd novamente para atualizar o PATH.
  pause
  exit /b 0
)
powershell.exe -NoProfile -Command "$ErrorActionPreference='Stop'; Set-Location -LiteralPath (Get-Location).Path; $php=(Get-Command php.exe).Source; $dir=(& $php -n -r 'echo PHP_BINDIR;'); if ($LASTEXITCODE -ne 0) {throw 'PHP indisponivel'}; $opts=@(); $mods=(& $php -m); foreach($m in 'pdo_sqlite','zip','mbstring','curl'){if($mods -notcontains $m){$opts+=@('-d',('extension='+$dir+'\ext\php_'+$m+'.dll'))}}; $mods=(& $php @opts -m); foreach($m in 'pdo_sqlite','zip','mbstring','curl','SimpleXML'){if($mods -notcontains $m){throw ('Falta a extensao PHP '+$m)}}; & $php @opts -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);'; if($LASTEXITCODE -ne 0){throw 'Atualize o PHP para 8.1 ou superior'}; if(!(Test-Path -LiteralPath 'config.local.php') -and !$env:DEMANDAS_SENHA){$env:DEMANDAS_SENHA=[guid]::NewGuid().ToString('N').Substring(0,16); Write-Host ('Senha temporaria desta execucao: '+$env:DEMANDAS_SENHA) -ForegroundColor Cyan}; $listener=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,8080); $listener.Start(); $listener.Stop(); Write-Host 'Mantenha esta janela aberta. Para parar, pressione Ctrl+C.'; Start-Process 'http://127.0.0.1:8080/login.php'; & $php @opts -S 127.0.0.1:8080 -t .; exit $LASTEXITCODE"
if errorlevel 1 goto falha
exit /b 0
:falha
echo Nao foi possivel iniciar. Confira o aviso acima e os requisitos no README.md.
pause
exit /b 1
