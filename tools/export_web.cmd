@echo off
rem Builds the browser version of the game into backend\public\game, where the
rem website's play page loads it. Needs Godot 4.8 and its export templates
rem (Godot: Editor > Manage Export Templates > Download and Install).
rem Set GODOT to your Godot console executable if it is not in C:\Godot.
setlocal
if "%GODOT%"=="" set "GODOT=C:\Godot\Godot_v4.8-stable_win64_console.exe"
cd /d "%~dp0.."
if not exist backend\public\game mkdir backend\public\game
"%GODOT%" --headless --path . --export-release "Web" backend/public/game/index.html
if errorlevel 1 exit /b 1
rem Apache (XAMPP) may not know the .wasm type; php artisan serve does.
> backend\public\game\.htaccess echo AddType application/wasm .wasm
echo Built backend\public\game. Open a deck on the website and press Play.
