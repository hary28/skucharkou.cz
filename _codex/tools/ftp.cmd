@echo off
setlocal
set "PYTHON=%USERPROFILE%\.cache\codex-runtimes\codex-primary-runtime\dependencies\python\python.exe"
if exist "%PYTHON%" (
    "%PYTHON%" -B "%~dp0deploy-ftp.py" %*
) else (
    python -B "%~dp0deploy-ftp.py" %*
)
exit /b %errorlevel%
