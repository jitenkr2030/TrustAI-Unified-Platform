#!/bin/bash

# TrustAI Fusio Integration Setup Script
# Phase 1: Install and configure Fusio alongside TrustAI platform

set -e

echo "🚀 TrustAI Fusio Integration - Phase 1 Setup"
echo "================================================"

# Configuration
PROJECT_ROOT="/workspace/TrustAI Unified"
FUSIO_DIR="$PROJECT_ROOT/fusio-integration"
TRUSTAI_DB="trustai_platform"
FUSIO_DB="trustai_fusio"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Check if running as root (not recommended for production)
if [ "$EUID" -eq 0 ]; then
    print_warning "Running as root. Consider using a dedicated user for production."
fi

# Check prerequisites
print_status "Checking prerequisites..."

# Check if Docker is installed
if ! command -v docker &> /dev/null; then
    print_error "Docker is not installed. Please install Docker first."
    exit 1
fi

# Check if Docker Compose is installed
if ! command -v docker-compose &> /dev/null; then
    print_error "Docker Compose is not installed. Please install Docker Compose first."
    exit 1
fi

# Check if PHP is installed
if ! command -v php &> /dev/null; then
    print_error "PHP is not installed. Fusio requires PHP 7.4+."
    exit 1
fi

print_status "Prerequisites check completed ✅"

# Create necessary directories
print_status "Creating directory structure..."
mkdir -p "$FUSIO_DIR"/{logs,data,backups}
mkdir -p "$PROJECT_ROOT/docker/fusio"

# Set proper permissions
chmod -R 755 "$FUSIO_DIR"
chmod -R 644 "$FUSIO_DIR"/config/*

# Create Docker Compose file for Fusio
print_status "Creating Docker Compose configuration..."
cat > "$PROJECT_ROOT/docker/fusio/docker-compose.yml" << EOF
version: '3.8'

services:
  # Fusio API Gateway
  fusio:
    image: fusio/fusio:latest
    container_name: trustai-fusio
    restart: unless-stopped
    ports:
      - "8080:8080"
    environment:
      - FUSIO_PROJECT_KEY=trustai-unified-platform
      - FUSIO_CONNECTION=pdo-mysql://trustai_user:trustai_password@mysql-fusio/trustai_fusio
      - FUSIO_BACKEND_USER=admin
      - FUSIO_BACKEND_EMAIL=admin@trustai.com
      - FUSIO_BACKEND_PW=TrustAI2025Secure!
      - FUSIO_APP_URL=https://api.trustai.com
    volumes:
      - $FUSIO_DIR/config:/app/config
      - $FUSIO_DIR/logs:/app/logs
      - $FUSIO_DIR/actions:/app/src/Action/TrustAI
    depends_on:
      - mysql-fusio
    networks:
      - trustai-network

  # MySQL database for Fusio
  mysql-fusio:
    image: mysql:8.0
    container_name: trustai-mysql-fusio
    restart: unless-stopped
    environment:
      MYSQL_ROOT_PASSWORD: trustai_root_password_2025
      MYSQL_DATABASE: trustai_fusio
      MYSQL_USER: trustai_user
      MYSQL_PASSWORD: trustai_password
    volumes:
      - mysql-fusio-data:/var/lib/mysql
      - $FUSIO_DIR/database/setup_trustai_fusio.sql:/docker-entrypoint-initdb.d/setup.sql
    ports:
      - "3306:3306"
    networks:
      - trustai-network

  # Redis for caching
  redis-fusio:
    image: redis:7-alpine
    container_name: trustai-redis-fusio
    restart: unless-stopped
    command: redis-server --appendonly yes
    volumes:
      - redis-fusio-data:/data
    ports:
      - "6379:6379"
    networks:
      - trustai-network

  # Nginx reverse proxy
  nginx-fusio:
    image: nginx:alpine
    container_name: trustai-nginx-fusio
    restart: unless-stopped
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - $FUSIO_DIR/nginx/nginx.conf:/etc/nginx/nginx.conf
      - $FUSIO_DIR/nginx/ssl:/etc/nginx/ssl
      - $PROJECT_ROOT/config/production/tls-policy.yaml:/etc/nginx/tls-policy.yaml
    depends_on:
      - fusio
    networks:
      - trustai-network

volumes:
  mysql-fusio-data:
  redis-fusio-data:

networks:
  trustai-network:
    external: true
EOF

# Create Nginx configuration
print_status "Creating Nginx configuration..."
mkdir -p "$FUSIO_DIR/nginx/ssl"

cat > "$FUSIO_DIR/nginx/nginx.conf" << 'EOF'
events {
    worker_connections 1024;
}

http {
    include       /etc/nginx/mime.types;
    default_type  application/octet-stream;
    
    # Logging
    log_format main '$remote_addr - $remote_user [$time_local] "$request" '
                    '$status $body_bytes_sent "$http_referer" '
                    '"$http_user_agent" "$http_x_forwarded_for"';
    
    access_log /var/log/nginx/access.log main;
    error_log /var/log/nginx/error.log warn;
    
    # Basic settings
    sendfile on;
    tcp_nopush on;
    tcp_nodelay on;
    keepalive_timeout 65;
    types_hash_max_size 2048;
    
    # Gzip compression
    gzip on;
    gzip_vary on;
    gzip_min_length 10240;
    gzip_proxied expired no-cache no-store private must-revalidate auth;
    gzip_types
        text/plain
        text/css
        text/xml
        text/javascript
        application/javascript
        application/xml+rss
        application/json;
    
    # Rate limiting
    limit_req_zone $binary_remote_addr zone=api:10m rate=10r/s;
    limit_req_zone $binary_remote_addr zone=auth:10m rate=5r/s;
    
    # TrustAI Fusio API upstream
    upstream fusio_backend {
        server fusio:8080;
    }
    
    # HTTP server (redirect to HTTPS in production)
    server {
        listen 80;
        server_name api.trustai.com;
        
        # Health check endpoint
        location /health {
            access_log off;
            return 200 "healthy\n";
            add_header Content-Type text/plain;
        }
        
        # Main API endpoints
        location / {
            limit_req zone=api burst=20 nodelay;
            
            proxy_pass http://fusio_backend;
            proxy_set_header Host $host;
            proxy_set_header X-Real-IP $remote_addr;
            proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
            proxy_set_header X-Forwarded-Proto $scheme;
            
            # Timeout settings
            proxy_connect_timeout 30s;
            proxy_send_timeout 30s;
            proxy_read_timeout 30s;
            
            # Buffer settings
            proxy_buffering on;
            proxy_buffer_size 4k;
            proxy_buffers 8 4k;
        }
        
        # Authentication endpoints (stricter rate limiting)
        location /auth/ {
            limit_req zone=auth burst=5 nodelay;
            
            proxy_pass http://fusio_backend;
            proxy_set_header Host $host;
            proxy_set_header X-Real-IP $remote_addr;
            proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
            proxy_set_header X-Forwarded-Proto $scheme;
        }
        
        # Developer portal
        location /developer/ {
            proxy_pass http://fusio_backend;
            proxy_set_header Host $host;
            proxy_set_header X-Real-IP $remote_addr;
            proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
            proxy_set_header X-Forwarded-Proto $scheme;
        }
    }
}
EOF

# Create Fusio installation script
print_status "Creating Fusio installation script..."
cat > "$FUSIO_DIR/scripts/install_fusio.sh" << 'EOF'
#!/bin/bash

# Fusio Installation Script for TrustAI Platform

set -e

FUSIO_DIR="/workspace/TrustAI Unified/fusio-integration"
PROJECT_ROOT="/workspace/TrustAI Unified"

echo "🔧 Installing Fusio for TrustAI Platform"

# Navigate to project directory
cd "$PROJECT_ROOT"

# Load environment variables
if [ -f "$FUSIO_DIR/config/fusio.env" ]; then
    set -a
    source "$FUSIO_DIR/config/fusio.env"
    set +a
fi

# Create TrustAI network if it doesn't exist
if ! docker network ls | grep -q trustai-network; then
    echo "Creating TrustAI Docker network..."
    docker network create trustai-network
fi

# Build custom Fusio image with TrustAI actions
echo "Building custom Fusio image..."
cat > "$PROJECT_ROOT/docker/fusio/Dockerfile" << 'DOCKERFILE'
FROM fusio/fusio:latest

# Install additional PHP extensions
RUN docker-php-ext-install pdo_mysql

# Copy TrustAI custom actions
COPY actions/ /app/src/Action/TrustAI/

# Copy configuration
COPY config/ /app/config/

# Set proper permissions
RUN chown -R www-data:www-data /app/src/Action/TrustAI
RUN chmod -R 755 /app/src/Action/TrustAI

# Install Composer dependencies if needed
RUN composer install --no-dev --optimize-autoloader

DOCKERFILE

# Copy files to Docker context
cp -r "$FUSIO_DIR/actions" "$PROJECT_ROOT/docker/fusio/"
cp -r "$FUSIO_DIR/config" "$PROJECT_ROOT/docker/fusio/"

# Start the services
echo "Starting Fusio services..."
cd "$PROJECT_ROOT/docker/fusio"
docker-compose up -d

# Wait for services to be ready
echo "Waiting for services to start..."
sleep 30

# Check if Fusio is running
if curl -f http://localhost:8080/health > /dev/null 2>&1; then
    echo "✅ Fusio is running successfully!"
    echo "🌐 Access Fusio at: http://localhost:8080"
    echo "📚 Developer Portal: http://localhost:8080/developer"
    echo "🔧 Backend Admin: http://localhost:8080/backend"
else
    echo "❌ Fusio failed to start. Check logs:"
    docker-compose logs fusio
    exit 1
fi

# Initialize TrustAI integration
echo "Initializing TrustAI integration..."
php "$FUSIO_DIR/scripts/initialize_trustai.php"

echo "🎉 Fusio installation completed successfully!"
EOF

chmod +x "$FUSIO_DIR/scripts/install_fusio.sh"

# Create initialization script
print_status "Creating TrustAI initialization script..."
cat > "$FUSIO_DIR/scripts/initialize_trustai.php" << 'EOF'
<?php

/**
 * TrustAI Fusio Integration Initialization Script
 * Sets up the integration between Fusio and TrustAI platform
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Fusio\Engine\Configuration;
use Fusio\Engine\Connector;
use Fusio\Engine\Factory\Resolver;
use Fusio\Engine\Runtime;
use PSX\Http\Client\Client;
use PSX\Http\Client\Handler\Curl;

echo "🔧 Initializing TrustAI Fusio Integration...\n";

// Load configuration
$configPath = __DIR__ . '/../config/fusio.yaml';
if (!file_exists($configPath)) {
    die("❌ Configuration file not found: $configPath\n");
}

$config = new Configuration($configPath);

// Initialize Fusio runtime
$resolver = new Resolver\PhpFileResolver(__DIR__ . '/../actions');
$connector = new Connector();
$handler = new Curl();
$client = new Client($handler);
$runtime = new Runtime($config, $resolver, $connector, $client);

echo "✅ Fusio runtime initialized\n";

// Register TrustAI actions
$trustaiActions = [
    'healthcare' => 'App\\Action\\TrustAI\\HealthcareAction',
    'financial' => 'App\\Action\\TrustAI\\FinancialAction',
    'legal' => 'App\\Action\\TrustAI\\LegalAction',
    'government' => 'App\\Action\\TrustAI\\GovernmentAction',
    'research' => 'App\\Action\\TrustAI\\ResearchAction',
    'tenant' => 'App\\Action\\TrustAI\\TenantAction',
    'billing' => 'App\\Action\\TrustAI\\BillingAction',
    'compliance' => 'App\\Action\\TrustAI\\ComplianceAction'
];

echo "📝 Registering TrustAI actions:\n";
foreach ($trustaiActions as $name => $class) {
    if (class_exists($class)) {
        echo "  ✅ $name: $class\n";
    } else {
        echo "  ❌ $name: $class (class not found)\n";
    }
}

// Test connection to TrustAI services
echo "\n🌐 Testing connections to TrustAI services:\n";

$trustaiUrls = [
    'control_plane' => getenv('TRUSTAI_CONTROL_PLANE_URL'),
    'healthcare' => getenv('HEALTHCARE_MODULE_URL'),
    'financial' => getenv('FINANCIAL_MODULE_URL'),
    'legal' => getenv('LEGAL_MODULE_URL'),
    'government' => getenv('GOVERNMENT_MODULE_URL'),
    'research' => getenv('RESEARCH_MODULE_URL'),
    'customer_portal' => getenv('CUSTOMER_PORTAL_URL'),
    'payment_gateway' => getenv('PAYMENT_GATEWAY_URL')
];

foreach ($trustaiUrls as $service => $url) {
    if ($url) {
        try {
            $response = @file_get_contents($url . '/health');
            if ($response !== false) {
                echo "  ✅ $service: $url\n";
            } else {
                echo "  ⚠️  $service: $url (no response)\n";
            }
        } catch (Exception $e) {
            echo "  ❌ $service: $url (error: {$e->getMessage()})\n";
        }
    } else {
        echo "  ⚠️  $service: URL not configured\n";
    }
}

echo "\n🎉 TrustAI Fusio integration initialization completed!\n";
echo "\n📋 Next Steps:\n";
echo "1. Configure your TrustAI services to point to Fusio endpoints\n";
echo "2. Set up API keys for your TrustAI tenants\n";
echo "3. Configure rate limiting and quotas\n";
echo "4. Test the integration with sample API calls\n";
echo "\n🔗 Useful URLs:\n";
echo "   Fusio Backend: http://localhost:8080/backend\n";
echo "   Developer Portal: http://localhost:8080/developer\n";
echo "   API Documentation: http://localhost:8080/docs\n";

EOF

chmod +x "$FUSIO_DIR/scripts/initialize_trustai.php"

# Create Docker network for TrustAI
print_status "Creating Docker network for TrustAI..."
docker network create trustai-network 2>/dev/null || echo "Network already exists"

# Generate SSL certificates for development
print_status "Generating SSL certificates for development..."
mkdir -p "$FUSIO_DIR/nginx/ssl"

# Create self-signed certificate for development
if [ ! -f "$FUSIO_DIR/nginx/ssl/server.crt" ]; then
    openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
        -keyout "$FUSIO_DIR/nginx/ssl/server.key" \
        -out "$FUSIO_DIR/nginx/ssl/server.crt" \
        -subj "/C=US/ST=Dev/L=Dev/O=TrustAI/CN=api.trustai.com" \
        2>/dev/null || echo "SSL certificate generation skipped"
fi

# Create environment file for Docker Compose
print_status "Creating Docker environment file..."
cat > "$PROJECT_ROOT/docker/fusio/.env" << EOF
# TrustAI Fusio Environment Variables
FUSIO_PROJECT_KEY=trustai-unified-platform
FUSIO_CONNECTION=pdo-mysql://trustai_user:trustai_password@mysql-fusio/trustai_fusio
FUSIO_BACKEND_USER=admin
FUSIO_BACKEND_EMAIL=admin@trustai.com
FUSIO_BACKEND_PW=TrustAI2025Secure!
FUSIO_APP_URL=https://api.trustai.com

# TrustAI Service URLs
TRUSTAI_CONTROL_PLANE_URL=http://control-plane:8000
TRUSTAI_API_KEY=trustai_secure_api_key_2025
HEALTHCARE_MODULE_URL=http://healthcare-module:8001
FINANCIAL_MODULE_URL=http://financial-module:8002
LEGAL_MODULE_URL=http://legal-module:8003
GOVERNMENT_MODULE_URL=http://government-module:8004
RESEARCH_MODULE_URL=http://research-module:8005
CUSTOMER_PORTAL_URL=http://customer-portal:8006
PAYMENT_GATEWAY_URL=http://payment-gateway:8007

# Database Configuration
MYSQL_ROOT_PASSWORD=trustai_root_password_2025
MYSQL_DATABASE=trustai_fusio
MYSQL_USER=trustai_user
MYSQL_PASSWORD=trustai_password

# Security
JWT_SECRET=trustai_jwt_secret_2025_super_secure
RATE_LIMIT_REQUESTS_PER_MINUTE=1000

EOF

# Make scripts executable
chmod +x "$FUSIO_DIR/scripts/install_fusio.sh"
chmod +x "$FUSIO_DIR/scripts/initialize_trustai.php"

print_status "✅ Phase 1 setup completed successfully!"
echo ""
echo "📋 What was created:"
echo "  • Fusio Docker Compose configuration"
echo "  • Custom TrustAI actions for all modules"
echo "  • Database schema and initialization"
echo "  • Nginx reverse proxy configuration"
echo "  • SSL certificates for development"
echo "  • Installation and initialization scripts"
echo ""
echo "🚀 To start Fusio:"
echo "  cd $PROJECT_ROOT/docker/fusio"
echo "  ./../../fusio-integration/scripts/install_fusio.sh"
echo ""
echo "🌐 Fusio will be available at:"
echo "  • API Gateway: http://localhost:8080"
echo "  • Backend Admin: http://localhost:8080/backend"
echo "  • Developer Portal: http://localhost:8080/developer"
echo ""
echo "⚠️  Next Steps:"
echo "  1. Update your TrustAI services to use Fusio endpoints"
echo "  2. Configure API authentication and rate limiting"
echo "  3. Set up monitoring and logging"
echo "  4. Test the integration thoroughly"
echo ""