#!/bin/bash

# 1. Start the Telegram Bot Polling in the background
# We redirect output to /dev/null to keep logs clean, or use error_log
php bot.php &

# 2. Start Apache in the foreground (keeps container running)
docker-php-entrypoint apache2-foreground