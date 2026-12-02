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

rem --- 3. Le o endereco publico (ou o erro) nos registros (logs) do tunel ---
echo.
echo  [3/3] Esperando o endereco publico (pode levar uns 20 segundos)...
set "ARQUIVO=%TEMP%\vendacerta_url.txt"
set /a TENTATIVA=0

:esperar
set /a TENTATIVA+=1
set "URL="
timeout /t 2 /nobreak >nul
powershell -NoProfile -Command "$log = docker logs vendacerta_tunel 2>&1 | Out-String; $m = [regex]::Matches($log, 'https://[a-z0-9-]+\.trycloudflare\.com'); if ($m.Count) { $m[$m.Count-1].Value } elseif ($log -match 'provisioning failed|status 429|failed to request') { 'FALHOU' }" > "%ARQUIVO%"
set /p URL=<"%ARQUIVO%"
if "%URL%"=="FALHOU" goto cloudflare_recusou
if defined URL goto pronto
if %TENTATIVA% lss 30 goto esperar
goto cloudflare_recusou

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
call :logins
start "" "%URL%"
echo  Pressione qualquer tecla para TIRAR o sistema da internet...
pause >nul
docker compose --profile online stop tunel
goto encerrado

rem ===================== Plano B: localhost.run =====================
:cloudflare_recusou
del "%ARQUIVO%" >nul 2>&1
docker compose --profile online stop tunel >nul 2>&1
echo.
echo  [AVISO] A Cloudflare nao liberou o tunel agora. Ultimas linhas:
echo.
docker logs --tail 3 vendacerta_tunel
echo.
echo  Isso costuma ser limite temporario do servico gratuito (erro 429).
echo  Voce pode esperar uns 15 minutos e rodar de novo, ou usar agora
echo  o caminho alternativo gratuito (localhost.run).
echo.
choice /c SN /n /m "  Usar o caminho alternativo agora? [S/N] "
if errorlevel 2 goto fim_sem_tunel

where ssh >nul 2>&1
if errorlevel 1 goto sem_ssh

echo.
echo  ==========================================================
echo    Conectando ao localhost.run...
echo.
echo    Daqui a pouco aparece uma linha parecida com:
echo      xxxxxxxx.lhr.life tunneled with tls termination, https://xxxxxxxx.lhr.life
echo.
echo    O endereco https://...lhr.life e o que voce manda para o pessoal.
echo    (Para copiar: selecione o endereco com o mouse e aperte Enter.)
echo.
echo    Se perguntar "Are you sure you want to continue connecting",
echo    digite yes e aperte Enter.
echo.
echo    Para TIRAR o sistema da internet: Ctrl + C ou feche esta janela.
echo  ==========================================================
call :logins
ssh -o StrictHostKeyChecking=accept-new -o ServerAliveInterval=30 -R 80:localhost:8080 nokey@localhost.run
goto encerrado

rem ===================== Mensagens =====================
:logins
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
exit /b 0

:encerrado
echo.
echo  Pronto: o sistema saiu da internet. Ele continua rodando so
echo  no seu computador, em http://localhost:8080
timeout /t 6 >nul
exit /b 0

:fim_sem_tunel
echo.
echo  Tudo bem. Rode este arquivo de novo daqui a uns 15 minutos.
echo  O sistema continua rodando no seu computador: http://localhost:8080
echo.
pause
exit /b 0

:sem_ssh
echo.
echo  [ERRO] O comando ssh nao foi encontrado neste Windows.
echo         Ative em: Configuracoes ^> Aplicativos ^> Recursos opcionais
echo         ^> Adicionar recurso ^> "Cliente OpenSSH". Depois rode de novo.
echo.
pause
exit /b 1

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
