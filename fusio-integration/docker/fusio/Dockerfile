# TrustAI Custom Fusio Dockerfile
# Extends official Fusio image with TrustAI integrations

FROM fusio/fusio:latest

# Metadata
LABEL maintainer="TrustAI Platform <dev@trustai.com>"
LABEL description="TrustAI Unified Platform - Fusio API Gateway"
LABEL version="2.0.0"

# Install system dependencies
RUN apt-get update && apt-get install -y \
    curl \
    wget \
    git \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions required for TrustAI integration
RUN docker-php-ext-install pdo_mysql pdo pdo_mysqli mysqli

# Install Composer for PHP dependency management
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# Set working directory
WORKDIR /app

# Copy TrustAI custom actions
COPY actions/ /app/src/Action/TrustAI/

# Copy authentication handlers
COPY auth/ /app/src/Auth/

# Copy configuration files
COPY config/ /app/config/

# Set proper permissions for TrustAI files
RUN chown -R www-data:www-data /app/src/Action/TrustAI /app/src/Auth \
    && chmod -R 755 /app/src/Action/TrustAI /app/src/Auth \
    && chmod -R 644 /app/config/*

# Install PHP dependencies if requirements.txt exists
COPY requirements.txt /app/
RUN if [ -f requirements.txt ]; then composer install --no-dev --optimize-autoloader; fi

# Create necessary directories
RUN mkdir -p /app/logs \
    && mkdir -p /app/data \
    && mkdir -p /app/backups \
    && chown -R www-data:www-data /app/logs /app/data /app/backups

# Copy startup script
COPY docker/entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/entrypoint.sh

# Health check
HEALTHCHECK --interval=30s --timeout=10s --start-period=5s --retries=3 \
    CMD curl -f http://localhost:8080/health || exit 1

# Expose port
EXPOSE 8080

# Set environment variables
ENV FUSIO_APP_ENV=production
ENV PHP_OPCACHE_ENABLE=1
ENV PHP_MEMORY_LIMIT=512M
ENV PHP_MAX_EXECUTION_TIME=300

# Use custom entrypoint
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

# Default command
CMD ["php", "bin/fusio", "serve"]