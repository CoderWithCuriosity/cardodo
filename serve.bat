@echo off
title Cardcode local server
cd /d "%~dp0"
echo Open http://localhost:8000 in your browser. Press Ctrl+C here to stop.
php -S localhost:8000 router.php
pause
