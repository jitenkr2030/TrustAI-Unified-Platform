#!/bin/bash

# TrustAI Fusio Docker Entrypoint Script
# Handles startup initialization and health checks

set -e

echo "🚀 Starting TrustAI Fusio Integration..."

# Wait for database to be ready
echo "⏳ Waiting for database..."
until mysqladmin ping -h"${MYSQL_HOST:-mysql-fusio}" --silent; do
    echo "Database is unavailable - sleeping"
    sleep 2
done
echo "✅ Database is ready!"

# Run database migrations if needed
echo "🔄 Running database migrations..."
php bin/fusio migrate

# Create backend user if it doesn't exist
echo "👤 Setting up backend user..."
php bin/fusio adduser \
    --user="${FUSIO_BACKEND_USER:-admin}" \
    --email="${FUSIO_BACKEND_EMAIL:-admin@trustai.com}" \
    --password="${FUSIO_BACKEND_PW:-admin}"

# Install Fusio marketplace apps
echo "📦 Installing Fusio marketplace apps..."
php bin/fusio marketplace:install fusio

# Test TrustAI connectivity
echo "🔗 Testing TrustAI service connectivity..."

# Function to test service connectivity
test_service() {
    local service_name=$1
    local url=$2
    
    if [ -n "$url" ]; then
        if curl -sf --max-time 5 "$url/health" > /dev/null 2>&1; then
            echo "  ✅ $service_name: Connected"
        else
            echo "  ⚠️  $service_name: Not reachable (this is OK for development)"
        fi
    fi
}

test_service "Control Plane" "${TRUSTAI_CONTROL_PLANE_URL}"
test_service "Healthcare Module" "${HEALTHCARE_MODULE_URL}"
test_service "Financial Module" "${FINANCIAL_MODULE_URL}"
test_service "Legal Module" "${LEGAL_MODULE_URL}"
test_service "Government Module" "${GOVERNMENT_MODULE_URL}"
test_service "Research Module" "${RESEARCH_MODULE_URL}"
test_service "Customer Portal" "${CUSTOMER_PORTAL_URL}"
test_service "Payment Gateway" "${PAYMENT_GATEWAY_URL}"

# Initialize TrustAI integration
echo "🔧 Initializing TrustAI integration..."
if [ -f "/app/src/Action/TrustAI/HealthcareAction.php" ]; then
    echo "  ✅ Healthcare actions loaded"
else
    echo "  ❌ Healthcare actions not found"
fi

if [ -f "/app/src/Action/TrustAI/FinancialAction.php" ]; then
    echo "  ✅ Financial actions loaded"
else
    echo "  ❌ Financial actions not found"
fi

# Set permissions for logs and data directories
chown -R www-data:www-data /app/logs /app/data /app/backups 2>/dev/null || true

# Create logrotate configuration for Fusio logs
cat > /etc/logrotate.d/trustai-fusio << EOF
/app/logs/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 0644 www-data www-data
    postrotate
        # Signal fusio to reopen log files
        if [ -f /app/tmp/fusio.pid ]; then
            kill -USR1 \$(cat /app/tmp/fusio.pid)
        fi
    endscript
}
EOF

# Start Fusio with custom configuration
echo "🌟 Starting Fusio server..."

# Set JVM options for better performance
export JAVA_OPTS="-Xmx1g -Xms512m"

# Start the application
exec "$@"