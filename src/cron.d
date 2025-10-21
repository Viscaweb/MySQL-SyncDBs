# MySQL Database Synchronization Cron Job
# Runs every 5 minutes with file lock to prevent overlapping executions

*/5 * * * * /usr/bin/flock -n /tmp/mysql-sync.lock /usr/local/bin/php /app/sync.php > /dev/null 2>&1