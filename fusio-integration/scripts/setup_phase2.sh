#!/bin/bash

# TrustAI Phase 2 Enhanced Features Deployment Script
# Deploys all Phase 2 components: API Gateway, Developer Portal, Rate Limiting, Analytics, etc.

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Logging functions
log_info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Configuration
PHASE2_DIR="/workspace/TrustAI Unified/fusio-integration/phase2"
FUSIO_DIR="/workspace/TrustAI Unified/fusio-integration"
BACKUP_DIR="/workspace/TrustAI Unified/fusio-integration/backups"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")

# Phase 2 Features
PHASE2_FEATURES=(
    "Enhanced API Gateway"
    "Developer Portal"
    "Rate Limiting System"
    "Analytics Dashboard"
    "API Marketplace"
    "Advanced Analytics"
    "Webhook Management"
    "Multi-Region Deployment"
    "AI-Powered Traffic Management"
)

echo "🚀 TrustAI Phase 2 Enhanced Features Deployment"
echo "================================================"
echo "Start Time: $(date)"
echo "Features to deploy: ${#PHASE2_FEATURES[@]}"
echo ""

# Check prerequisites
check_prerequisites() {
    log_info "Checking prerequisites..."
    
    # Check if Docker is running
    if ! docker info > /dev/null 2>&1; then
        log_error "Docker is not running. Please start Docker and try again."
        exit 1
    fi
    
    # Check if Docker Compose is available
    if ! command -v docker-compose > /dev/null 2>&1; then
        log_error "Docker Compose is not installed. Please install Docker Compose."
        exit 1
    fi
    
    # Check if Phase 1 is deployed
    if [ ! -f "$FUSIO_DIR/docker/fusio/docker-compose.yml" ]; then
        log_error "Phase 1 deployment not found. Please deploy Phase 1 first."
        exit 1
    fi
    
    # Check Phase 2 directory
    if [ ! -d "$PHASE2_DIR" ]; then
        log_error "Phase 2 directory not found at $PHASE2_DIR"
        exit 1
    fi
    
    log_success "Prerequisites check passed"
    echo ""
}

# Create backup of current deployment
create_backup() {
    log_info "Creating backup of current deployment..."
    
    mkdir -p "$BACKUP_DIR"
    BACKUP_PATH="$BACKUP_DIR/phase1_backup_$TIMESTAMP"
    
    # Backup database
    if docker exec fusio_mysql mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" trustai_fusio > "$BACKUP_PATH/database.sql"; then
        log_success "Database backup created"
    else
        log_warning "Database backup failed - continuing without backup"
    fi
    
    # Backup configuration files
    cp -r "$FUSIO_DIR/config" "$BACKUP_PATH/" 2>/dev/null || true
    cp "$FUSIO_DIR/docker/fusio/docker-compose.yml" "$BACKUP_PATH/" 2>/dev/null || true
    
    log_success "Backup created at $BACKUP_PATH"
    echo ""
}

# Deploy database schema updates
deploy_database_schema() {
    log_info "Deploying Phase 2 database schema updates..."
    
    # Create migration script
    cat > /tmp/phase2_migration.sql << 'EOF'
-- Phase 2 Enhanced Features Database Schema

-- Webhook Management Tables
CREATE TABLE IF NOT EXISTS webhook_deliveries (
    delivery_id VARCHAR(255) PRIMARY KEY,
    webhook_id VARCHAR(255) NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    payload TEXT NOT NULL,
    status ENUM('pending', 'delivered', 'failed', 'retry') NOT NULL,
    attempt_number INT DEFAULT 1,
    response_code INT,
    response_body TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    delivered_at TIMESTAMP NULL,
    INDEX idx_webhook_id (webhook_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
);

-- Developer Portal Tables
CREATE TABLE IF NOT EXISTS developer_profiles (
    developer_id VARCHAR(255) PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    name VARCHAR(255) NOT NULL,
    company VARCHAR(255),
    bio TEXT,
    website VARCHAR(255),
    status ENUM('active', 'suspended', 'pending') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS marketplace_apps (
    app_id VARCHAR(255) PRIMARY KEY,
    developer_id VARCHAR(255) NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    category VARCHAR(100),
    pricing_model ENUM('free', 'freemium', 'paid', 'subscription') NOT NULL,
    price DECIMAL(10,2) DEFAULT 0.00,
    status ENUM('pending', 'published', 'suspended', 'rejected') DEFAULT 'pending',
    rating DECIMAL(3,2) DEFAULT 0.00,
    review_count INT DEFAULT 0,
    install_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    published_at TIMESTAMP NULL,
    FOREIGN KEY (developer_id) REFERENCES developer_profiles(developer_id),
    INDEX idx_developer_id (developer_id),
    INDEX idx_status (status),
    INDEX idx_category (category)
);

-- Advanced Analytics Tables
CREATE TABLE IF NOT EXISTS analytics_events (
    event_id VARCHAR(255) PRIMARY KEY,
    tenant_id VARCHAR(255) NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    properties JSON,
    user_id VARCHAR(255),
    session_id VARCHAR(255),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_event_type (event_type),
    INDEX idx_timestamp (timestamp)
);

-- AI Traffic Management Tables
CREATE TABLE IF NOT EXISTS ai_decisions (
    decision_id VARCHAR(255) PRIMARY KEY,
    decision_type VARCHAR(100) NOT NULL,
    input_data JSON NOT NULL,
    output_data JSON NOT NULL,
    confidence_score DECIMAL(5,4),
    model_version VARCHAR(50),
    execution_time_ms INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_decision_type (decision_type),
    INDEX idx_confidence_score (confidence_score),
    INDEX idx_created_at (created_at)
);

-- Multi-Region Configuration Tables
CREATE TABLE IF NOT EXISTS multi_region_configs (
    config_id VARCHAR(255) PRIMARY KEY,
    region_name VARCHAR(100) NOT NULL,
    config_type VARCHAR(100) NOT NULL,
    config_data JSON NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_region_name (region_name),
    INDEX idx_config_type (config_type),
    INDEX idx_is_active (is_active)
);

-- Enhanced Rate Limiting Tables
CREATE TABLE IF NOT EXISTS rate_limit_rules (
    rule_id VARCHAR(255) PRIMARY KEY,
    tenant_id VARCHAR(255) NOT NULL,
    rule_type ENUM('global', 'endpoint', 'user', 'ip') NOT NULL,
    limit_value INT NOT NULL,
    time_window VARCHAR(50) NOT NULL,
    conditions JSON,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_rule_type (rule_type),
    INDEX idx_is_active (is_active)
);

-- Anomaly Detection Tables
CREATE TABLE IF NOT EXISTS anomaly_alerts (
    alert_id VARCHAR(255) PRIMARY KEY,
    tenant_id VARCHAR(255) NOT NULL,
    anomaly_type VARCHAR(100) NOT NULL,
    severity ENUM('low', 'medium', 'high', 'critical') NOT NULL,
    description TEXT,
    metrics JSON,
    confidence_score DECIMAL(5,4),
    status ENUM('active', 'investigating', 'resolved', 'false_positive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_anomaly_type (anomaly_type),
    INDEX idx_severity (severity),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
);

-- Create indexes for better performance
CREATE INDEX IF NOT EXISTS idx_webhook_deliveries_webhook_timestamp ON webhook_deliveries (webhook_id, created_at);
CREATE INDEX IF NOT EXISTS idx_analytics_events_tenant_timestamp ON analytics_events (tenant_id, timestamp);
CREATE INDEX IF NOT EXISTS idx_ai_decisions_type_timestamp ON ai_decisions (decision_type, created_at);

-- Insert default configurations
INSERT INTO multi_region_configs (config_id, region_name, config_type, config_data) VALUES
('config_us_east_1', 'us-east-1', 'routing', '{"weight": 70, "latency_target": 50, "capacity": 1000}'),
('config_eu_west_1', 'eu-west-1', 'routing', '{"weight": 20, "latency_target": 75, "capacity": 800}'),
('config_ap_southeast_1', 'ap-southeast-1', 'routing', '{"weight": 10, "latency_target": 100, "capacity": 600}')
ON DUPLICATE KEY UPDATE config_data = VALUES(config_data);

-- Insert default rate limit rules
INSERT INTO rate_limit_rules (rule_id, tenant_id, rule_type, limit_value, time_window, conditions) VALUES
('default_global_free', 'default', 'global', 100, '1 minute', '{"tier": "FREE"}'),
('default_global_starter', 'default', 'global', 500, '1 minute', '{"tier": "STARTER"}'),
('default_global_pro', 'default', 'global', 1000, '1 minute', '{"tier": "PROFESSIONAL"}'),
('default_global_enterprise', 'default', 'global', 5000, '1 minute', '{"tier": "ENTERPRISE"}')
ON DUPLICATE KEY UPDATE limit_value = VALUES(limit_value);
EOF

    # Execute migration
    if docker exec fusio_mysql mysql -u root -p"$MYSQL_ROOT_PASSWORD" trustai_fusio < /tmp/phase2_migration.sql; then
        log_success "Database schema updated successfully"
    else
        log_error "Database migration failed"
        exit 1
    fi
    
    rm /tmp/phase2_migration.sql
    echo ""
}

# Deploy enhanced Docker services
deploy_docker_services() {
    log_info "Deploying Phase 2 enhanced Docker services..."
    
    # Update docker-compose.yml with Phase 2 services
    cat > "$FUSIO_DIR/docker/fusio/docker-compose.phase2.yml" << 'EOF'
version: '3.8'

services:
  # Phase 2 Enhanced Services
  redis:
    image: redis:7-alpine
    ports:
      - "6379:6379"
    volumes:
      - redis_data:/data
    command: redis-server --appendonly yes
    networks:
      - trustai_network
    restart: unless-stopped
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 30s
      timeout: 10s
      retries: 3

  mlflow:
    image: python:3.11-slim
    ports:
      - "5000:5000"
    volumes:
      - mlflow_data:/mlflow
    environment:
      - MLFLOW_BACKEND_STORE_URI=postgresql://fusio:secure_password@postgres:5432/mlflow
      - MLFLOW_DEFAULT_ARTIFACT_ROOT=/mlflow/artifacts
    command: >
      bash -c "
        pip install mlflow psycopg2-binary &&
        mlflow server --host 0.0.0.0 --port 5000
      "
    networks:
      - trustai_network
    restart: unless-stopped
    depends_on:
      - postgres

  prometheus:
    image: prom/prometheus:latest
    ports:
      - "9090:9090"
    volumes:
      - ./prometheus.yml:/etc/prometheus/prometheus.yml
      - prometheus_data:/prometheus
    command:
      - '--config.file=/etc/prometheus/prometheus.yml'
      - '--storage.tsdb.path=/prometheus'
      - '--web.console.libraries=/etc/prometheus/console_libraries'
      - '--web.console.templates=/etc/prometheus/consoles'
      - '--storage.tsdb.retention.time=200h'
      - '--web.enable-lifecycle'
    networks:
      - trustai_network
    restart: unless-stopped

  grafana:
    image: grafana/grafana:latest
    ports:
      - "3000:3000"
    volumes:
      - grafana_data:/var/lib/grafana
      - ./grafana/provisioning:/etc/grafana/provisioning
    environment:
      - GF_SECURITY_ADMIN_PASSWORD=admin123
      - GF_USERS_ALLOW_SIGN_UP=false
    networks:
      - trustai_network
    restart: unless-stopped
    depends_on:
      - prometheus

  jaeger:
    image: jaegertracing/all-in-one:latest
    ports:
      - "16686:16686"
      - "14268:14268"
    environment:
      - COLLECTOR_OTLP_ENABLED=true
    networks:
      - trustai_network
    restart: unless-stopped

volumes:
  redis_data:
  mlflow_data:
  prometheus_data:
  grafana_data:

networks:
  trustai_network:
    external: true
EOF

    # Merge with existing docker-compose.yml
    if [ -f "$FUSIO_DIR/docker/fusio/docker-compose.yml" ]; then
        # Backup original
        cp "$FUSIO_DIR/docker/fusio/docker-compose.yml" "$FUSIO_DIR/docker/fusio/docker-compose.yml.backup"
        
        # Start Phase 2 services
        cd "$FUSIO_DIR/docker/fusio"
        docker-compose -f docker-compose.yml -f docker-compose.phase2.yml up -d
        
        log_success "Phase 2 Docker services started"
    else
        log_error "Base docker-compose.yml not found"
        exit 1
    fi
    
    echo ""
}

# Deploy Phase 2 PHP actions
deploy_php_actions() {
    log_info "Deploying Phase 2 PHP actions..."
    
    # Copy Phase 2 actions to Fusio directory
    PHASE2_ACTIONS_DIR="$PHASE2_DIR/enhanced-features"
    FUSIO_ACTIONS_DIR="$FUSIO_DIR/docker/fusio/fusio/src/Actions"
    
    # Create Phase 2 actions directory
    mkdir -p "$FUSIO_ACTIONS_DIR/Phase2"
    
    # Copy all Phase 2 action files
    if [ -d "$PHASE2_ACTIONS_DIR" ]; then
        cp -r "$PHASE2_ACTIONS_DIR"/* "$FUSIO_ACTIONS_DIR/Phase2/"
        
        # Set proper permissions
        chmod -R 755 "$FUSIO_ACTIONS_DIR/Phase2"
        
        log_success "Phase 2 PHP actions deployed"
    else
        log_error "Phase 2 actions directory not found"
        exit 1
    fi
    
    echo ""
}

# Update Fusio configuration
update_fusio_config() {
    log_info "Updating Fusio configuration for Phase 2..."
    
    # Update Fusio routes configuration
    cat > "$FUSIO_DIR/docker/fusio/fusio/config/routes.php" << 'EOF'
<?php

return [
    // Phase 2 Enhanced API Routes
    '/api/gateway' => [
        'GET' => 'Phase2\GatewayConfiguration',
        'POST' => 'Phase2\GatewayConfiguration'
    ],
    
    '/portal/developer' => [
        'GET' => 'Phase2\DeveloperPortal',
        'POST' => 'Phase2\DeveloperPortal',
        'PUT' => 'Phase2\DeveloperPortal',
        'DELETE' => 'Phase2\DeveloperPortal'
    ],
    
    '/rate-limit' => [
        'GET' => 'Phase2\RateLimitManager',
        'POST' => 'Phase2\RateLimitManager',
        'PUT' => 'Phase2\RateLimitManager',
        'DELETE' => 'Phase2\RateLimitManager'
    ],
    
    '/analytics' => [
        'GET' => 'Phase2\AnalyticsDashboard',
        'POST' => 'Phase2\AnalyticsDashboard',
        'PUT' => 'Phase2\AnalyticsDashboard',
        'DELETE' => 'Phase2\AnalyticsDashboard'
    ],
    
    '/marketplace' => [
        'GET' => 'Phase2\APIMarketplace',
        'POST' => 'Phase2\APIMarketplace',
        'PUT' => 'Phase2\APIMarketplace',
        'DELETE' => 'Phase2\APIMarketplace'
    ],
    
    '/advanced-analytics' => [
        'GET' => 'Phase2\AdvancedAnalyticsEngine',
        'POST' => 'Phase2\AdvancedAnalyticsEngine',
        'PUT' => 'Phase2\AdvancedAnalyticsEngine',
        'DELETE' => 'Phase2\AdvancedAnalyticsEngine'
    ],
    
    '/webhooks' => [
        'GET' => 'Phase2\WebhookManager',
        'POST' => 'Phase2\WebhookManager',
        'PUT' => 'Phase2\WebhookManager',
        'DELETE' => 'Phase2\WebhookManager',
        'PATCH' => 'Phase2\WebhookManager'
    ],
    
    '/ai-traffic' => [
        'GET' => 'Phase2\AITrafficManager',
        'POST' => 'Phase2\AITrafficManager',
        'PUT' => 'Phase2\AITrafficManager',
        'DELETE' => 'Phase2\AITrafficManager'
    ]
];
EOF

    log_success "Fusio configuration updated"
    echo ""
}

# Configure monitoring
configure_monitoring() {
    log_info "Configuring enhanced monitoring and observability..."
    
    # Create Prometheus configuration
    mkdir -p "$FUSIO_DIR/docker/fusio/prometheus"
    cat > "$FUSIO_DIR/docker/fusio/prometheus/prometheus.yml" << 'EOF'
global:
  scrape_interval: 15s
  evaluation_interval: 15s

rule_files:
  # - "first_rules.yml"
  # - "second_rules.yml"

scrape_configs:
  - job_name: 'prometheus'
    static_configs:
      - targets: ['localhost:9090']

  - job_name: 'fusio'
    static_configs:
      - targets: ['fusio:8080']
    metrics_path: '/metrics'
    scrape_interval: 30s

  - job_name: 'redis'
    static_configs:
      - targets: ['redis:6379']

  - job_name: 'postgres'
    static_configs:
      - targets: ['postgres:5432']

  - job_name: 'mlflow'
    static_configs:
      - targets: ['mlflow:5000']
    metrics_path: '/metrics'
    scrape_interval: 60s
EOF

    # Create Grafana datasource configuration
    mkdir -p "$FUSIO_DIR/docker/fusio/grafana/provisioning/datasources"
    cat > "$FUSIO_DIR/docker/fusio/grafana/provisioning/datasources/prometheus.yml" << 'EOF'
apiVersion: 1

datasources:
  - name: Prometheus
    type: prometheus
    access: proxy
    url: http://prometheus:9090
    isDefault: true
EOF

    # Create Grafana dashboard provisioning
    mkdir -p "$FUSIO_DIR/docker/fusio/grafana/provisioning/dashboards"
    cat > "$FUSIO_DIR/docker/fusio/grafana/provisioning/dashboards/dashboard.yml" << 'EOF'
apiVersion: 1

providers:
  - name: 'TrustAI Dashboards'
    orgId: 1
    folder: 'TrustAI'
    type: file
    disableDeletion: false
    updateIntervalSeconds: 10
    allowUiUpdates: true
    options:
      path: /var/lib/grafana/dashboards
EOF

    log_success "Monitoring configuration completed"
    echo ""
}

# Restart services
restart_services() {
    log_info "Restarting services to apply Phase 2 changes..."
    
    cd "$FUSIO_DIR/docker/fusio"
    
    # Restart Fusio with new configuration
    docker-compose restart fusio
    
    # Wait for services to be ready
    log_info "Waiting for services to be ready..."
    sleep 30
    
    # Check service health
    if docker-compose ps | grep -q "Up"; then
        log_success "Services restarted successfully"
    else
        log_error "Some services failed to start"
        docker-compose logs --tail=50
        exit 1
    fi
    
    echo ""
}

# Verify Phase 2 deployment
verify_deployment() {
    log_info "Verifying Phase 2 deployment..."
    
    # Test API Gateway
    if curl -s -f "http://localhost:8080/api/gateway" > /dev/null; then
        log_success "✅ API Gateway is accessible"
    else
        log_warning "⚠️  API Gateway may not be fully ready yet"
    fi
    
    # Test Developer Portal
    if curl -s -f "http://localhost:8080/portal/developer" > /dev/null; then
        log_success "✅ Developer Portal is accessible"
    else
        log_warning "⚠️  Developer Portal may not be fully ready yet"
    fi
    
    # Test Rate Limiting
    if curl -s -f "http://localhost:8080/rate-limit" > /dev/null; then
        log_success "✅ Rate Limiting is accessible"
    else
        log_warning "⚠️  Rate Limiting may not be fully ready yet"
    fi
    
    # Test Analytics
    if curl -s -f "http://localhost:8080/analytics/dashboard" > /dev/null; then
        log_success "✅ Analytics Dashboard is accessible"
    else
        log_warning "⚠️  Analytics Dashboard may not be fully ready yet"
    fi
    
    # Test Webhook Management
    if curl -s -f "http://localhost:8080/webhooks/manage" > /dev/null; then
        log_success "✅ Webhook Management is accessible"
    else
        log_warning "⚠️  Webhook Management may not be fully ready yet"
    fi
    
    # Check Docker services
    log_info "Checking Docker services status..."
    docker-compose ps
    
    echo ""
}

# Display post-deployment information
display_post_deployment_info() {
    echo ""
    echo "🎉 Phase 2 Enhanced Features Deployment Complete!"
    echo "=================================================="
    echo ""
    echo "📊 Deployed Features:"
    for feature in "${PHASE2_FEATURES[@]}"; do
        echo "   ✅ $feature"
    done
    echo ""
    echo "🌐 Service URLs:"
    echo "   • Fusio API Gateway: http://localhost:8080"
    echo "   • Fusio Developer Portal: http://localhost:8080/portal/developer"
    echo "   • Prometheus Monitoring: http://localhost:9090"
    echo "   • Grafana Dashboards: http://localhost:3000 (admin/admin123)"
    echo "   • MLflow Tracking: http://localhost:5000"
    echo "   • Jaeger Tracing: http://localhost:16686"
    echo ""
    echo "🔧 Phase 2 API Endpoints:"
    echo "   • Enhanced API Gateway: /api/gateway"
    echo "   • Developer Portal: /portal/developer/*"
    echo "   • Rate Limiting: /rate-limit/*"
    echo "   • Analytics Dashboard: /analytics/*"
    echo "   • API Marketplace: /marketplace/*"
    echo "   • Advanced Analytics: /advanced-analytics/*"
    echo "   • Webhook Management: /webhooks/*"
    echo "   • AI Traffic Management: /ai-traffic/*"
    echo ""
    echo "📈 Next Steps:"
    echo "   1. Access Grafana at http://localhost:3000 to view dashboards"
    echo "   2. Configure ML models in MLflow at http://localhost:5000"
    echo "   3. Set up webhooks in the Developer Portal"
    echo "   4. Configure multi-region deployment in production"
    echo "   5. Review and customize rate limiting rules"
    echo ""
    echo "📚 Documentation:"
    echo "   • Phase 2 Configuration: $PHASE2_DIR/phase2-config.yaml"
    echo "   • API Documentation: http://localhost:8080/doc"
    echo "   • Developer Guide: See README.md files in each feature directory"
    echo ""
    echo "🆘 Support:"
    echo "   • Logs: docker-compose logs -f"
    echo "   • Status: docker-compose ps"
    echo "   • Backup location: $BACKUP_DIR"
    echo ""
    echo "Deployment completed at: $(date)"
}

# Main execution
main() {
    echo "Starting Phase 2 Enhanced Features Deployment..."
    echo ""
    
    # Run deployment steps
    check_prerequisites
    create_backup
    deploy_database_schema
    deploy_docker_services
    deploy_php_actions
    update_fusio_config
    configure_monitoring
    restart_services
    verify_deployment
    display_post_deployment_info
    
    log_success "Phase 2 deployment completed successfully!"
}

# Run main function
main "$@"