# MySQL Database Synchronization Cron Job
# Runs every 5 minutes
*/5 * * * * /usr/local/bin/php /app/sync.php > /dev/null 2>&1

# Optional: Log cron output (uncomment if you want cron logs)
# */5 * * * * /usr/local/bin/php /app/sync.php >> /app/logs/cron.log 2>&1
