@echo off
title VendaCerta - tirar da internet
cd /d "%~dp0"
echo Tirando o VendaCerta da internet (desligando o tunel da Cloudflare)...
docker compose --profile online stop tunel
echo Pronto. O sistema continua rodando so no seu computador: http://localhost:8080
timeout /t 5 >nul
