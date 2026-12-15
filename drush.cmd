@echo off
setlocal DisableDelayedExpansion
rem Drupal's CLI loads Drush 15 commands from the site container.
if not exist "%~dp0vendor\bin\dr" (
  echo Drupal CLI missing. Run composer install in the project directory. 1>&2
  exit /b 1
)
php "%~dp0vendor\bin\dr" %*
exit /b %ERRORLEVEL%
