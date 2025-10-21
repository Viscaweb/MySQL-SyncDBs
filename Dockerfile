FROM php:8.3-cli

# Install MySQL client and required extensions
RUN apt-get update && apt-get install -y \
    default-mysql-client \
    cron \
    && rm -rf /var/lib/apt/lists/*

# Install PHP MySQL extension
RUN docker-php-ext-install mysqli pdo pdo_mysql

# Create app directory
WORKDIR /app

# Copy application files
COPY src/ /app/
COPY logs/ /app/logs/

# Make scripts executable
RUN chmod +x /app/sync.php

# Set up cron
RUN crontab /app/cron.d

# Create logs directory and set permissions
RUN mkdir -p /app/logs && chmod 755 /app/logs

# Start cron in foreground
CMD ["cron", "-f"]
