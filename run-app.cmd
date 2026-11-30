@echo off
setlocal
pushd "%~dp0" || exit /b 1

if not exist ".env" (
    copy /-y ".env.example" ".env" >nul || goto :failed
)

if not exist "vendor\autoload.php" (
    call composer install || goto :failed
)

if not exist "node_modules\.bin\vite.cmd" (
    call npm ci || goto :failed
)

if not defined APP_KEY (
    findstr /x /c:"APP_KEY=" ".env" >nul && (
        php artisan key:generate --no-interaction || goto :failed
    )
)

echo Open the Laravel URL shown below, usually http://localhost:8000.
call composer run dev
if errorlevel 1 goto :failed

popd
exit /b 0

:failed
echo.
echo CISC SchedFlow could not start. Check the error above.
pause
popd
exit /b 1
