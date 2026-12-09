@echo off
REM Win Projects AI — starts the local prediction service on http://127.0.0.1:5005 (keep this window open)
cd /d "%~dp0"
if not exist .venv\Scripts\python.exe (echo Run setup.bat first. & pause & exit /b 1)
title Win Projects AI service (127.0.0.1:5005)
.venv\Scripts\python.exe app.py
pause
