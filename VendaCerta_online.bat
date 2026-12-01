@echo off
setlocal
title VendaCerta - teste online
cd /d "%~dp0"

echo.
echo  ==========================================================
echo    VendaCerta - colocar o sistema online para testes
echo  ==========================================================
echo.

rem --- 1. Docker Desktop precisa estar aberto ---
docker info >nul 2>&1
if errorlevel 1 goto sem_docker

echo  [1/3] Ligando o sistema (banco de dados + PHP)...
docker compose up -d
if errorlevel 1 goto erro_compose

rem --- 2. Liga o tunel da Cloudflare (container novo a cada vez = endereco novo) ---
echo.
echo  [2/3] Abrindo o tunel da Cloudflare...
docker compose --profile online up -d --force-recreate tunel
if errorlevel 1 goto erro_compose

rem --- 3. Le o endereco publico nos registros (logs) do tunel ---
echo.
echo  [3/3] Esperando o endereco publico (pode levar uns 20 segundos)...
set "ARQUIVO=%TEMP%\vendacerta_url.txt"
set "URL="
set /a TENTATIVA=0

:esperar
set /a TENTATIVA+=1
timeout /t 2 /nobreak >nul
powershell -NoProfile -Command "$m = docker logs vendacerta_tunel 2>&1 | Select-String -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -Last 1; if ($m) { $m.Matches[0].Value }" > "%ARQUIVO%"
set /p URL=<"%ARQUIVO%"
if defined URL goto pronto
if %TENTATIVA% lss 30 goto esperar
goto sem_url

:pronto
del "%ARQUIVO%" >nul 2>&1
echo %URL%| clip
echo.
echo  ==========================================================
echo    PRONTO! Endereco para mandar para o pessoal testar:
echo.
echo      %URL%
echo.
echo    (ja foi copiado: e so colar com Ctrl+V no WhatsApp)
echo  ==========================================================
echo.
echo    Logins de teste:
echo      clebson@lojaexemplo.com   senha 123456   (administrador da loja)
echo      allana@lojaexemplo.com    senha 123456   (vendedora)
echo      admin@vendacerta.com      senha admin123 (admin da plataforma)
echo.
echo    IMPORTANTE:
echo     - O endereco so funciona com esta janela aberta e o PC ligado.
echo     - Cada vez que voce rodar este arquivo, o endereco muda.
echo     - Qualquer pessoa com o link consegue abrir o sistema.
echo.
start "" "%URL%"
echo  Pressione qualquer tecla para TIRAR o sistema da internet...
pause >nul
docker compose --profile online stop tunel
echo.
echo  Pronto: o sistema saiu da internet. Ele continua rodando so
echo  no seu computador, em http://localhost:8080
timeout /t 6 >nul
exit /b 0

:sem_docker
echo  [ERRO] O Docker Desktop nao esta aberto.
echo         Abra o Docker Desktop, espere aparecer "Engine running"
echo         e rode este arquivo de novo.
echo.
pause
exit /b 1

:erro_compose
echo.
echo  [ERRO] Nao consegui ligar os containers. Veja a mensagem acima.
echo.
pause
exit /b 1

:sem_url
echo.
echo  [ERRO] A Cloudflare nao devolveu o endereco a tempo.
echo         Confira sua internet e rode de novo. Ultimas linhas do tunel:
echo.
docker logs --tail 15 vendacerta_tunel
echo.
pause
exit /b 1
