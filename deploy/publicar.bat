@echo off
REM ==========================================================================
REM NotaPix - publica as alteracoes: grava no Git, envia ao GitHub e atualiza a VPS.
REM Uso (na pasta do projeto):   deploy\publicar.bat "o que mudou"
REM ==========================================================================
setlocal
cd /d "%~dp0.."

set MSG=%~1
if "%MSG%"=="" set MSG=Atualizacao

echo.
echo == 1/3 Gravando as alteracoes
git add .
git commit -m "%MSG%"
if errorlevel 1 (
    echo.
    echo Nada novo para gravar. Se voce acabou de extrair um zip, confira se extraiu na pasta certa.
    goto fim
)

echo.
echo == 2/3 Enviando ao GitHub
git push
if errorlevel 1 goto erro

echo.
echo == 3/3 Atualizando o servidor (senha do root da VPS)
ssh root@179.198.102.40 "bash /var/www/notapix/deploy/atualizar.sh"
if errorlevel 1 goto erro

echo.
echo Pronto: alteracoes no ar.
goto fim

:erro
echo.
echo *** Deu erro. Copie a tela e mande para o suporte.
:fim
endlocal
