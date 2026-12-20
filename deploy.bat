@echo off
rem Mirror the plugin into the Local site, leaving out git, tests and dev tooling.
robocopy "C:\Projects\el-build-access" "C:\Users\dough\Local Sites\engineering-leadership\app\public\wp-content\plugins\el-build-access" /MIR /NFL /NDL /NJH /NP /XD .git node_modules vendor tests bin .claude /XF .wp-env.json .wp-env.override.json package.json package-lock.json composer.json composer.lock phpunit.xml.dist .phpunit.result.cache RELEASING.md deploy.bat .gitattributes .gitignore
if %ERRORLEVEL% GEQ 8 (echo Deploy FAILED & exit /b 1)
echo Deploy complete
exit /b 0
