@echo off
REM Win Projects AI — first installation on a computer (Python 3.10+ must be installed: https://www.python.org)
cd /d "%~dp0"
echo [1/4] Creating the private Python environment (ai\.venv)...
python -m venv .venv || py -3 -m venv .venv || (echo Python not found: install it from python.org, tick "Add python.exe to PATH". & pause & exit /b 1)
echo [2/4] Installing the libraries...
.venv\Scripts\python.exe -m pip install --disable-pip-version-check -r requirements.txt || (pause & exit /b 1)
echo [3/4] Generating the simulated project history...
.venv\Scripts\python.exe generate_dataset.py || (pause & exit /b 1)
echo [4/4] Training the delay model...
.venv\Scripts\python.exe train.py || (pause & exit /b 1)
echo.
echo Done. Start the AI service with start-ai.bat (keep its window open while using the site).
pause
