@echo off
"%~dp0..\vendor\bin\phpunit" --group integration --testdox
pause