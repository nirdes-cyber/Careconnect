@echo off
title CareConnect Real-Time WebSocket Server
echo Starting CareConnect WebSocket Server (reads host/port/secret from .env)...
php "%~dp0server.php"
pause
