@echo off
rem Starts the TencentDB Agent Memory gateway on http://127.0.0.1:8421. The first run installs it.
cd /d "%~dp0"
if not exist node_modules call npm install --omit=optional --ignore-scripts --no-audit --no-fund
node start.mjs
