#!/bin/bash

# TrustAI Phase 3: Monetization Platform Setup Script
# Comprehensive deployment script for Phase 3 monetization features
# 
# Features Deployed:
# - Usage Tracking Engine
# - Billing Integration Engine  
# - Tier Management Engine
# - Partner Program Engine
# - Enterprise SLA Engine
# - Payment Processing
# - Analytics Dashboard
# - Monitoring Stack
# 
# Author: TrustAI Platform
# Version: 3.0.0

set -e  # Exit on any error

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
PROJECT_NAME="TrustAI Phase 3"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"
LOG_FILE="$PROJECT_ROOT/logs/setup_phase3_$(date +%Y%m%d_%H%M%S).log"

# Create logs directory
mkdir -p "$PROJECT_ROOT/logs"

# Logging function
log() {
    local message="$1"
    local timestamp=$(date '+%Y-%m-%d %H:%M:%S')
    echo -e "${GREEN}[${timestamp}]${NC} $message" | tee -a "$LOG_FILE"
}

log_error() {
    local message="$1"
    local timestamp=$(date '+%Y-%m-%d %H:%M:%S')
    echo -e "${RED}[${timestamp}] ERROR:${NC} $message" | tee -a "$LOG_FILE"
}

log_warning() {
    local message="$1"
    local timestamp=$(date '+%Y-%m-%d %H:%M:%S')
    echo -e "${YELLOW}[${timestamp}] WARNING:${NC} $message" | tee -a "$LOG_FILE"
}

log_info() {
    local message="$1"
    local timestamp=$(date '+%Y-%m-%d %H:%M:%S')
    echo -e "${BLUE}[${timestamp}] INFO:${NC} $message" | tee -a "$LOG_FILE"
}

# Print banner
print_banner() {
    echo -e "${BLUE}"
    cat << 'EOF'
╔══════════════════════════════════════════════════════════════╗
║                                                              ║
║         TrustAI Phase 3: Monetization Platform              ║
║                  Setup & Deployment                          ║
║                                                              ║
║  🔥 Usage Tracking Engine                                    ║
║  💳 Billing Integration Engine                               ║
║  ⚡ Tier Management Engine                                   ║
║  🤝 Partner Program Engine                                   ║
║  📋 Enterprise SLA Engine                                    ║
║  📊 Analytics Dashboard                                      ║
║  🔍 Monitoring Stack                                         ║
║                                                              ║
╚══════════════════════════════════════════════════════════════╝
EOF
    echo -e "${NC}"
}

# Check prerequisites
check_prerequisites() {
    log "Checking prerequisites..."
    
    # Check Docker
    if ! command -v docker &> /dev/null; then
        log_error "Docker is not installed. Please install Docker first."
        exit 1
    fi
    
    # Check Docker Compose
    if ! command -v docker-compose &> /dev/null && ! docker compose version &> /dev/null; then
        log_error "Docker Compose is not installed. Please install Docker Compose first."
        exit 1
    fi
    
    # Check available disk space (minimum 10GB)
    available_space=$(df -BG . | awk 'NR==2 {print $4}' | sed 's/G//')
    if [ "$available_space" -lt 10 ]; then
        log_warning "Available disk space is less than 10GB. Phase 3 may require more space."
    fi
    
    # Check available memory (minimum 4GB)
    available_memory=$(free -g | awk '/^Mem:/{print $2}')
    if [ "$available_memory" -lt 4 ]; then
        log_warning "Available memory is less than 4GB. Phase 3 performance may be affected."
    fi
    
    log "Prerequisites check completed successfully."
}

# Create environment file
create_env_file() {
    log "Creating environment configuration..."
    
    if [ ! -f "$PROJECT_ROOT/.env" ]; then
        cat > "$PROJECT_ROOT/.env" << 'EOF'
# TrustAI Phase 3 Environment Configuration
# Copy this file and update with your actual values

# Database Configuration
DB_HOST=mysql
DB_USER=trustai_fusio
DB_PASSWORD=secure_trustai_fusio_2024
DB_NAME=trustai_fusio

# Redis Configuration
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=trustai_redis_2024

# InfluxDB Configuration
INFLUXDB_HOST=influxdb
INFLUXDB_PORT=8086
INFLUXDB_USER=trustai_user
INFLUXDB_PASSWORD=trustai_influx_2024

# Stripe Payment Gateway
STRIPE_PUBLISHABLE_KEY=pk_test_your_stripe_publishable_key_here
STRIPE_SECRET_KEY=sk_test_your_stripe_secret_key_here
STRIPE_WEBHOOK_SECRET=whsec_your_webhook_secret_here

# PayPal Configuration
PAYPAL_CLIENT_ID=your_paypal_client_id_here
PAYPAL_CLIENT_SECRET=your_paypal_client_secret_here
PAYPAL_RETURN_URL=https://yourdomain.com/billing/success
PAYPAL_CANCEL_URL=https://yourdomain.com/billing/cancel

# AWS Configuration
AWS_ACCESS_KEY_ID=your_aws_access_key_id_here
AWS_ACCESS_KEY_SECRET=your_aws_secret_access_key_here
AWS_REGION=us-east-1
AWS_S3_BUCKET=trustai-partner-assets

# Email Configuration
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USERNAME=your_email@gmail.com
SMTP_PASSWORD=your_app_password
SMTP_ENCRYPTION=tls

# Slack Integration
SLACK_WEBHOOK_URL=https://hooks.slack.com/services/your/webhook/url

# MLflow Configuration
MLFLOW_PASSWORD=secure_mlflow_password

# Security
GRAFANA_ADMIN_PASSWORD=trustai_grafana_2024
MYSQL_ROOT_PASSWORD=trustai_root_2024
EOF
        
        log_warning "Environment file created at $PROJECT_ROOT/.env"
        log_warning "Please update the .env file with your actual configuration values before proceeding."
        
        read -p "Press Enter to continue after updating .env file..."
    else
        log "Environment file already exists."
    fi
}

# Create required directories
create_directories() {
    log "Creating required directories..."
    
    directories=(
        "$PROJECT_ROOT/logs"
        "$PROJECT_ROOT/data/mysql"
        "$PROJECT_ROOT/data/redis"
        "$PROJECT_ROOT/data/influxdb"
        "$PROJECT_ROOT/data/grafana"
        "$PROJECT_ROOT/data/prometheus"
        "$PROJECT_ROOT/data/mlflow"
        "$PROJECT_ROOT/ssl"
        "$PROJECT_ROOT/nginx/sites-enabled"
        "$PROJECT_ROOT/monitoring/grafana/dashboards"
        "$PROJECT_ROOT/monitoring/grafana/provisioning"
        "$PROJECT_ROOT/monitoring/prometheus"
        "$PROJECT_ROOT/services/usage-tracking"
        "$PROJECT_ROOT/services/billing"
        "$PROJECT_ROOT/services/tier-management"
        "$PROJECT_ROOT/services/partner-program"
        "$PROJECT_ROOT/services/enterprise-sla"
        "$PROJECT_ROOT/services/payment-processor"
        "$PROJECT_ROOT/services/job-processor"
        "$PROJECT_ROOT/services/notification"
    )
    
    for dir in "${directories[@]}"; do
        mkdir -p "$dir"
        log "Created directory: $dir"
    done
}

# Generate SSL certificates
generate_ssl_certificates() {
    log "Generating SSL certificates..."
    
    if [ ! -f "$PROJECT_ROOT/ssl/trustai.crt" ]; then
        openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
            -keyout "$PROJECT_ROOT/ssl/trustai.key" \
            -out "$PROJECT_ROOT/ssl/trustai.crt" \
            -subj "/C=US/ST=State/L=City/O=TrustAI/CN=localhost"
        
        log "SSL certificates generated successfully."
    else
        log "SSL certificates already exist."
    fi
}

# Create database schema
create_database_schema() {
    log "Creating Phase 3 database schema..."
    
    # Create schema directory if it doesn't exist
    mkdir -p "$PROJECT_ROOT/database"
    
    # Generate Phase 3 schema SQL
    cat > "$PROJECT_ROOT/database/phase3-schema.sql" << 'EOF'
-- TrustAI Phase 3: Monetization Database Schema
-- Comprehensive schema for all monetization features

-- Usage Tracking Tables
CREATE TABLE IF NOT EXISTS usage_billing (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    endpoint VARCHAR(255) NOT NULL,
    method VARCHAR(10) NOT NULL,
    cost DECIMAL(10,6) NOT NULL DEFAULT 0.000000,
    response_time DECIMAL(10,2) NOT NULL,
    request_size INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_date (tenant_id, created_at),
    INDEX idx_endpoint_date (endpoint, created_at)
);

CREATE TABLE IF NOT EXISTS usage_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    metric VARCHAR(50) NOT NULL,
    current_value DECIMAL(10,2) NOT NULL,
    limit_value DECIMAL(10,2) NOT NULL,
    percentage DECIMAL(5,2) NOT NULL,
    severity ENUM('warning', 'critical') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_metric (tenant_id, metric)
);

-- Billing and Subscription Tables
CREATE TABLE IF NOT EXISTS subscription_plans (
    id VARCHAR(50) PRIMARY KEY,
    tier_name VARCHAR(50) NOT NULL,
    tier_display_name VARCHAR(100) NOT NULL,
    monthly_price DECIMAL(10,2) NOT NULL,
    yearly_price DECIMAL(10,2),
    stripe_price_id VARCHAR(100),
    paypal_plan_id VARCHAR(100),
    features JSON,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS subscription_tiers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tier_name VARCHAR(50) NOT NULL UNIQUE,
    tier_display_name VARCHAR(100) NOT NULL,
    tier_level INT NOT NULL,
    monthly_price DECIMAL(10,2) NOT NULL,
    monthly_request_limit INT,
    monthly_cost_limit DECIMAL(10,2),
    storage_limit_gb INT,
    concurrent_request_limit INT,
    features JSON,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    subscription_id VARCHAR(100),
    billing_cycle VARCHAR(20) NOT NULL,
    base_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    usage_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    status ENUM('pending', 'paid', 'failed', 'refunded') DEFAULT 'pending',
    due_date DATE,
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_cycle (tenant_id, billing_cycle),
    INDEX idx_status_date (status, created_at)
);

CREATE TABLE IF NOT EXISTS invoice_line_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT NOT NULL,
    description TEXT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
);

-- Partner Program Tables
CREATE TABLE IF NOT EXISTS partners (
    id VARCHAR(50) PRIMARY KEY,
    company_name VARCHAR(255) NOT NULL,
    contact_email VARCHAR(255) NOT NULL UNIQUE,
    contact_name VARCHAR(255) NOT NULL,
    website VARCHAR(255),
    partner_type ENUM('technology', 'reseller', 'integration') NOT NULL,
    business_category VARCHAR(100),
    revenue_model ENUM('subscription', 'usage', 'one_time') NOT NULL,
    target_market VARCHAR(255),
    integration_requirements TEXT,
    expected_monthly_volume DECIMAL(15,2),
    status ENUM('pending', 'active', 'suspended', 'rejected') DEFAULT 'pending',
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    verification_date TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status_type (status, partner_type)
);

CREATE TABLE IF NOT EXISTS marketplace_apps (
    id VARCHAR(50) PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    category VARCHAR(100),
    pricing_model ENUM('free', 'subscription', 'usage_based') NOT NULL,
    price DECIMAL(10,2),
    features JSON,
    documentation_url VARCHAR(255),
    support_email VARCHAR(255),
    integration_type ENUM('api', 'webhook', 'sdk') NOT NULL,
    api_spec JSON,
    screenshots JSON,
    demo_url VARCHAR(255),
    status ENUM('draft', 'review', 'published', 'rejected', 'suspended') DEFAULT 'draft',
    rating DECIMAL(3,2) DEFAULT 0.00,
    installation_count INT DEFAULT 0,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (partner_id) REFERENCES partners(id),
    INDEX idx_status_category (status, category),
    INDEX idx_partner_status (partner_id, status)
);

CREATE TABLE IF NOT EXISTS partner_revenue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    app_id VARCHAR(50),
    amount DECIMAL(10,2) NOT NULL,
    platform_fee DECIMAL(10,2) NOT NULL,
    revenue_share_rate DECIMAL(5,2) NOT NULL,
    billing_period VARCHAR(20) NOT NULL,
    status ENUM('pending', 'paid') DEFAULT 'pending',
    payout_date TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (partner_id) REFERENCES partners(id),
    FOREIGN KEY (app_id) REFERENCES marketplace_apps(id),
    INDEX idx_partner_period (partner_id, billing_period),
    INDEX idx_status_date (status, created_at)
);

-- Enterprise SLA Tables
CREATE TABLE IF NOT EXISTS enterprise_slas (
    id VARCHAR(50) PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    sla_name VARCHAR(255) NOT NULL,
    sla_type ENUM('standard', 'premium', 'enterprise') NOT NULL,
    uptime_guarantee VARCHAR(10) NOT NULL,
    response_time_sla INT NOT NULL,
    resolution_time_sla INT NOT NULL,
    availability_hours ENUM('24/7', 'business_hours') NOT NULL,
    support_tier ENUM('basic', 'priority', 'dedicated') NOT NULL,
    penalty_structure JSON,
    reporting_frequency ENUM('daily', 'weekly', 'monthly') NOT NULL,
    compliance_requirements JSON,
    custom_metrics JSON,
    business_impact_level ENUM('low', 'medium', 'high', 'critical') NOT NULL,
    escalation_procedures JSON,
    monthly_price DECIMAL(10,2) NOT NULL,
    status ENUM('active', 'suspended', 'expired') DEFAULT 'active',
    effective_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expiry_date TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_status (tenant_id, status),
    INDEX idx_type_status (sla_type, status)
);

CREATE TABLE IF NOT EXISTS sla_monitoring_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sla_id VARCHAR(50) NOT NULL,
    config_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sla_id) REFERENCES enterprise_slas(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS sla_breaches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sla_id VARCHAR(50) NOT NULL,
    breach_type ENUM('uptime', 'response_time', 'resolution_time', 'availability') NOT NULL,
    breach_details JSON,
    severity ENUM('minor', 'major', 'critical') NOT NULL,
    penalty_amount DECIMAL(10,2) DEFAULT 0.00,
    resolution_time INT,
    resolved_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sla_id) REFERENCES enterprise_slas(id),
    INDEX idx_sla_date (sla_id, created_at),
    INDEX idx_type_severity (breach_type, severity)
);

-- Notification and Activity Tables
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    type VARCHAR(50) NOT NULL,
    data JSON,
    status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_type (tenant_id, type),
    INDEX idx_status_date (status, created_at)
);

CREATE TABLE IF NOT EXISTS billing_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    event_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_type (tenant_id, event_type)
);

CREATE TABLE IF NOT EXISTS billing_errors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    error_type VARCHAR(50) NOT NULL,
    error_message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_date (tenant_id, created_at)
);

CREATE TABLE IF NOT EXISTS tier_change_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    from_tier VARCHAR(50),
    to_tier VARCHAR(50) NOT NULL,
    change_type ENUM('upgrade', 'downgrade', 'manual') NOT NULL,
    reason VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_date (tenant_id, created_at)
);

CREATE TABLE IF NOT EXISTS access_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    feature VARCHAR(100),
    endpoint VARCHAR(255),
    access_granted BOOLEAN NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_feature (tenant_id, feature),
    INDEX idx_granted_date (access_granted, created_at)
);

CREATE TABLE IF NOT EXISTS partner_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    activity_type VARCHAR(50) NOT NULL,
    activity_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_partner_type (partner_id, activity_type)
);

CREATE TABLE IF NOT EXISTS sla_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    activity_type VARCHAR(50) NOT NULL,
    activity_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_type (tenant_id, activity_type)
);

-- Insert default subscription tiers
INSERT INTO subscription_tiers (tier_name, tier_display_name, tier_level, monthly_price, monthly_request_limit, monthly_cost_limit, storage_limit_gb, concurrent_request_limit, features) VALUES
('free', 'Free Tier', 1, 0.00, 1000, 10.00, 1, 5, '{"api_calls": true, "basic_analytics": true, "community_support": true}'),
('basic', 'Basic Tier', 2, 29.00, 10000, 100.00, 10, 20, '{"api_calls": true, "advanced_analytics": true, "email_support": true, "webhooks": true}'),
('pro', 'Professional Tier', 3, 99.00, 100000, 1000.00, 100, 100, '{"api_calls": true, "premium_analytics": true, "priority_support": true, "custom_integrations": true, "rate_limit_increase": true}'),
('enterprise', 'Enterprise Tier', 4, 499.00, 1000000, 10000.00, 1000, 500, '{"api_calls": true, "enterprise_analytics": true, "dedicated_support": true, "custom_developments": true, "sla_guarantee": true, "white_label": true}'),
('custom', 'Custom Enterprise', 5, 0.00, NULL, NULL, NULL, NULL, '{"unlimited": true, "custom_features": true, "dedicated_infrastructure": true, "custom_sla": true}');

-- Insert default subscription plans
INSERT INTO subscription_plans (id, tier_name, tier_display_name, monthly_price, yearly_price, features, status) VALUES
('free_plan', 'free', 'Free Plan', 0.00, 0.00, '{"api_calls": 1000, "storage": "1GB", "support": "community"}', 'active'),
('basic_monthly', 'basic', 'Basic Monthly', 29.00, 290.00, '{"api_calls": 10000, "storage": "10GB", "support": "email"}', 'active'),
('basic_yearly', 'basic', 'Basic Yearly', 290.00, 290.00, '{"api_calls": 120000, "storage": "120GB", "support": "email", "discount": "2_months_free"}', 'active'),
('pro_monthly', 'pro', 'Pro Monthly', 99.00, 990.00, '{"api_calls": 100000, "storage": "100GB", "support": "priority"}', 'active'),
('pro_yearly', 'pro', 'Pro Yearly', 990.00, 990.00, '{"api_calls": 1200000, "storage": "1200GB", "support": "priority", "discount": "2_months_free"}', 'active'),
('enterprise_monthly', 'enterprise', 'Enterprise Monthly', 499.00, 4989.00, '{"api_calls": 1000000, "storage": "1000GB", "support": "dedicated"}', 'active'),
('enterprise_yearly', 'enterprise', 'Enterprise Yearly', 4989.00, 4989.00, '{"api_calls": 12000000, "storage": "12000GB", "support": "dedicated", "discount": "2_months_free"}', 'active');

-- Insert endpoint pricing
CREATE TABLE IF NOT EXISTS endpoint_pricing (
    id INT AUTO_INCREMENT PRIMARY KEY,
    endpoint VARCHAR(255) NOT NULL,
    base_cost DECIMAL(10,6) NOT NULL DEFAULT 0.001000,
    cost_per_kb DECIMAL(10,6) NOT NULL DEFAULT 0.000100,
    cost_per_second DECIMAL(10,6) NOT NULL DEFAULT 0.010000,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_endpoint (endpoint)
);

INSERT INTO endpoint_pricing (endpoint, base_cost, cost_per_kb, cost_per_sec) VALUES
('*', 0.001000, 0.000100, 0.010000),
('financial/*', 0.002000, 0.000200, 0.020000),
('government/*', 0.005000, 0.000500, 0.050000),
('healthcare/*', 0.003000, 0.000300, 0.030000),
('legal/*', 0.002500, 0.000250, 0.025000),
('research/*', 0.001500, 0.000150, 0.015000);

-- Insert tier feature requirements
CREATE TABLE IF NOT EXISTS tier_feature_requirements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    feature_name VARCHAR(100) NOT NULL,
    tier_name VARCHAR(50) NOT NULL,
    required_tier_level INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tier_name) REFERENCES subscription_tiers(tier_name),
    INDEX idx_feature_tier (feature_name, tier_name)
);

INSERT INTO tier_feature_requirements (feature_name, tier_name, required_tier_level) VALUES
('advanced_analytics', 'pro', 3),
('custom_integrations', 'pro', 3),
('enterprise_analytics', 'enterprise', 4),
('sla_guarantee', 'enterprise', 4),
('white_label', 'enterprise', 4),
('dedicated_support', 'enterprise', 4);

EOF
        
        log "Database schema created successfully."
    else
        log "Database schema already exists."
    fi
    
    # Create monetization seed data
    cat > "$PROJECT_ROOT/database/monetization-seed.sql" << 'EOF'
-- TrustAI Phase 3: Monetization Seed Data
-- Sample data for testing monetization features

-- Sample tenants with different subscription tiers
INSERT INTO tenants (id, company_name, email, subscription_tier, subscription_status, monthly_revenue, account_status) VALUES
('tenant001', 'Acme Corp', 'admin@acme.com', 'enterprise', 'active', 5000.00, 'active'),
('tenant002', 'TechStart Inc', 'ceo@techstart.com', 'pro', 'active', 1200.00, 'active'),
('tenant003', 'SmallBiz LLC', 'owner@smallbiz.com', 'basic', 'active', 150.00, 'active'),
('tenant004', 'FreeUser Co', 'user@free.com', 'free', 'active', 0.00, 'active'),
('tenant005', 'Enterprise Ltd', 'cto@enterprise.com', 'enterprise', 'active', 15000.00, 'active');

-- Update tenants table to include Phase 3 fields
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS stripe_customer_id VARCHAR(100) NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS subscription_id VARCHAR(100) NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS subscription_status VARCHAR(20) DEFAULT 'inactive';
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS renewal_date DATE NULL;
ALTER TABLE tenants ADD COLUMN IF NOT EXISTS gateway VARCHAR(50) NULL;

-- Sample usage data for the last 30 days
DELIMITER //
CREATE PROCEDURE GenerateSampleUsageData()
BEGIN
    DECLARE i INT DEFAULT 1;
    DECLARE tenant_loop VARCHAR(50);
    DECLARE endpoint_loop VARCHAR(255);
    DECLARE method_loop VARCHAR(10);
    DECLARE request_count INT;
    DECLARE cost_loop DECIMAL(10,6);
    DECLARE response_time_loop DECIMAL(10,2);
    
    -- Sample endpoints
    SET @endpoints = 'financial/analysis,financial/reports,government/data,healthcare/analytics,legal/research,research/insights';
    
    WHILE i <= 1000 DO
        -- Random tenant
        SET tenant_loop = ELT(1 + FLOOR(RAND() * 4), 'tenant001', 'tenant002', 'tenant003', 'tenant004');
        
        -- Random endpoint
        SET endpoint_loop = ELT(1 + FLOOR(RAND() * 6), 'financial/analysis', 'financial/reports', 'government/data', 'healthcare/analytics', 'legal/research', 'research/insights');
        
        -- Random method
        SET method_loop = ELT(1 + FLOOR(RAND() * 3), 'GET', 'POST', 'PUT');
        
        -- Random cost and response time
        SET cost_loop = 0.001 + (RAND() * 0.01);
        SET response_time_loop = 100 + (RAND() * 900);
        
        -- Insert usage record
        INSERT INTO usage_billing (tenant_id, endpoint, method, cost, response_time, request_size, created_at)
        VALUES (
            tenant_loop,
            endpoint_loop,
            method_loop,
            cost_loop,
            response_time_loop,
            FLOOR(100 + (RAND() * 10000)),
            DATE_SUB(NOW(), INTERVAL FLOOR(RAND() * 30) DAY)
        );
        
        SET i = i + 1;
    END WHILE;
END //
DELIMITER ;

-- Generate sample usage data
CALL GenerateSampleUsageData();

-- Sample partner registrations
INSERT INTO partners (id, company_name, contact_email, contact_name, website, partner_type, business_category, revenue_model, target_market, status) VALUES
('partner001', 'DataFlow Solutions', 'contact@dataflow.com', 'John Smith', 'https://dataflow.com', 'technology', 'Data Analytics', 'usage', 'Enterprise', 'active'),
('partner002', 'CloudIntegrate Ltd', 'hello@cloudintegrate.com', 'Sarah Johnson', 'https://cloudintegrate.com', 'integration', 'Cloud Services', 'subscription', 'SMB', 'active'),
('partner003', 'APIMarket Pro', 'info@apimarket.com', 'Mike Chen', 'https://apimarket.com', 'reseller', 'API Marketplace', 'one_time', 'Developers', 'pending');

-- Sample marketplace apps
INSERT INTO marketplace_apps (id, partner_id, name, description, category, pricing_model, price, features, status) VALUES
('app001', 'partner001', 'DataFlow Analytics', 'Advanced data analytics platform', 'Analytics', 'subscription', 99.00, '{"real_time": true, "custom_dashboards": true, "api_access": true}', 'published'),
('app002', 'partner002', 'CloudSync Integration', 'Seamless cloud data synchronization', 'Integration', 'usage_based', 0.10, '{"multi_cloud": true, "real_time_sync": true}', 'published'),
('app003', 'partner001', 'Compliance Monitor', 'Automated compliance checking tool', 'Compliance', 'subscription', 149.00, '{"real_time_monitoring": true, "custom_rules": true}', 'review');

-- Sample SLA configurations
INSERT INTO enterprise_slas (id, tenant_id, sla_name, sla_type, uptime_guarantee, response_time_sla, resolution_time_sla, support_tier, monthly_price, status) VALUES
('sla001', 'tenant001', 'Enterprise Plus', 'enterprise', '99.99%', 200, 4, 'dedicated', 2500.00, 'active'),
('sla002', 'tenant005', 'Custom Enterprise', 'enterprise', '99.999%', 100, 2, 'dedicated', 5000.00, 'active');

-- Sample billing events
INSERT INTO billing_events (tenant_id, event_type, event_data) VALUES
('tenant001', 'subscription_created', '{"plan": "enterprise_monthly", "amount": 499.00}'),
('tenant002', 'usage_billed', '{"period": "2024-01", "amount": 156.78}'),
('tenant003', 'tier_upgraded', '{"from": "basic", "to": "pro", "amount": 70.00}');

-- Sample tier changes
INSERT INTO tier_change_log (tenant_id, from_tier, to_tier, change_type, reason) VALUES
('tenant003', 'basic', 'pro', 'upgrade', 'Usage exceeded basic limits'),
('tenant002', 'free', 'pro', 'upgrade', 'Business growth'),
('tenant004', 'pro', 'basic', 'downgrade', 'Cost optimization');

-- Sample access logs
INSERT INTO access_log (tenant_id, feature, endpoint, access_granted) VALUES
('tenant001', 'advanced_analytics', 'financial/analysis', 1),
('tenant002', 'custom_integrations', 'api/v2/custom', 1),
('tenant003', 'basic_analytics', 'healthcare/analytics', 1),
('tenant004', 'premium_feature', 'enterprise/dashboard', 0);

EOF
    
        log "Monetization seed data created successfully."
    fi
}

# Build and start services
deploy_services() {
    log "Starting Phase 3 deployment..."
    
    cd "$PROJECT_ROOT"
    
    # Build custom services first
    log "Building custom services..."
    docker-compose -f phase3-config.yaml build --parallel
    
    # Start core services first
    log "Starting core database services..."
    docker-compose -f phase3-config.yaml up -d mysql redis influxdb
    
    # Wait for databases to be ready
    log "Waiting for databases to be ready..."
    sleep 30
    
    # Start application services
    log "Starting application services..."
    docker-compose -f phase3-config.yaml up -d fusio
    
    # Wait for Fusio to be ready
    log "Waiting for Fusio to be ready..."
    sleep 20
    
    # Start monetization services
    log "Starting monetization services..."
    docker-compose -f phase3-config.yaml up -d usage-tracking billing-service tier-management partner-program enterprise-sla
    
    # Start monitoring and analytics
    log "Starting monitoring and analytics..."
    docker-compose -f phase3-config.yaml up -d prometheus grafana mlflow
    
    # Start supporting services
    log "Starting supporting services..."
    docker-compose -f phase3-config.yaml up -d nginx job-processor notification-service payment-processor
    
    # Start Stripe webhook listener
    log "Starting Stripe webhook listener..."
    docker-compose -f phase3-config.yaml up -d stripe-webhook
    
    log "All services started successfully!"
}

# Verify deployment
verify_deployment() {
    log "Verifying deployment..."
    
    services=(
        "mysql:3306"
        "redis:6379"
        "influxdb:8086"
        "fusio:8080"
        "prometheus:9090"
        "grafana:3000"
        "mlflow:5000"
        "nginx:80"
    )
    
    failed_services=()
    
    for service in "${services[@]}"; do
        IFS=':' read -r container port <<< "$service"
        
        if docker-compose -f "$PROJECT_ROOT/phase3-config.yaml" exec -T "$container" nc -z localhost "$port" 2>/dev/null; then
            log "✓ $container:$port is accessible"
        else
            log_error "✗ $container:$port is not accessible"
            failed_services+=("$service")
        fi
    done
    
    if [ ${#failed_services[@]} -eq 0 ]; then
        log "All services are running successfully!"
        return 0
    else
        log_error "Some services failed to start: ${failed_services[*]}"
        return 1
    fi
}

# Run health checks
run_health_checks() {
    log "Running health checks..."
    
    # Check Fusio health
    if curl -f -s http://localhost:8080/.well-known/health > /dev/null; then
        log "✓ Fusio health check passed"
    else
        log_error "✗ Fusio health check failed"
    fi
    
    # Check database connectivity
    if docker-compose -f "$PROJECT_ROOT/phase3-config.yaml" exec -T mysql mysql -u trustai_fusio -psecure_trustai_fusio_2024 -e "SELECT 1" trustai_fusio > /dev/null 2>&1; then
        log "✓ Database connectivity check passed"
    else
        log_error "✗ Database connectivity check failed"
    fi
    
    # Check Redis connectivity
    if docker-compose -f "$PROJECT_ROOT/phase3-config.yaml" exec -T redis redis-cli -a trustai_redis_2024 ping | grep -q PONG; then
        log "✓ Redis connectivity check passed"
    else
        log_error "✗ Redis connectivity check failed"
    fi
    
    # Check InfluxDB connectivity
    if curl -f -s http://localhost:8086/ping > /dev/null; then
        log "✓ InfluxDB connectivity check passed"
    else
        log_error "✗ InfluxDB connectivity check failed"
    fi
    
    log "Health checks completed."
}

# Display service URLs
display_service_urls() {
    log "Phase 3 deployment completed successfully!"
    echo
    echo -e "${GREEN}🔗 Service URLs:${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo -e "📊 Fusio API Gateway:        ${YELLOW}http://localhost:8080${NC}"
    echo -e "📈 Analytics Dashboard:      ${YELLOW}http://localhost:3000${NC} (admin/trustai_grafana_2024)"
    echo -e "📊 Monitoring (Prometheus):  ${YELLOW}http://localhost:9090${NC}"
    echo -e "🤖 MLflow:                   ${YELLOW}http://localhost:5000${NC}"
    echo -e "🌐 Load Balancer (Nginx):    ${YELLOW}http://localhost${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo
    echo -e "${GREEN}💰 Monetization Features:${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo -e "📊 Usage Tracking:           ${YELLOW}POST /monetization/usage/track${NC}"
    echo -e "💳 Billing Integration:      ${YELLOW}POST /monetization/billing/process${NC}"
    echo -e "⚡ Tier Management:          ${YELLOW}POST /monetization/tier/manage${NC}"
    echo -e "🤝 Partner Program:          ${YELLOW}POST /monetization/partner/register${NC}"
    echo -e "📋 Enterprise SLA:           ${YELLOW}POST /monetization/sla/manage${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo
    echo -e "${GREEN}📁 Important Files:${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo -e "📄 Configuration:            ${YELLOW}$PROJECT_ROOT/phase3-config.yaml${NC}"
    echo -e "🔐 Environment:              ${YELLOW}$PROJECT_ROOT/.env${NC}"
    echo -e "📊 Database Schema:          ${YELLOW}$PROJECT_ROOT/database/phase3-schema.sql${NC}"
    echo -e "📋 Setup Log:                ${YELLOW}$LOG_FILE${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo
    echo -e "${GREEN}🚀 Next Steps:${NC}"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
    echo -e "1. Update .env file with your API keys and configuration"
    echo -e "2. Configure payment gateways (Stripe, PayPal, etc.)"
    echo -e "3. Set up SSL certificates for production"
    echo -e "4. Configure monitoring dashboards"
    echo -e "5. Test monetization features with sample data"
    echo -e "6. Review and customize SLA templates"
    echo -e "7. Set up partner onboarding process"
    echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
}

# Cleanup function
cleanup() {
    log "Cleaning up..."
    if [ -f "$PROJECT_ROOT/.env.backup" ]; then
        mv "$PROJECT_ROOT/.env.backup" "$PROJECT_ROOT/.env"
    fi
}

# Main execution
main() {
    # Set up error handling
    trap cleanup EXIT
    
    print_banner
    
    log "Starting $PROJECT_NAME setup..."
    
    check_prerequisites
    create_env_file
    create_directories
    generate_ssl_certificates
    create_database_schema
    deploy_services
    
    if verify_deployment; then
        run_health_checks
        display_service_urls
        log "$PROJECT_NAME setup completed successfully!"
        exit 0
    else
        log_error "$PROJECT_NAME setup failed!"
        exit 1
    fi
}

# Handle script arguments
case "${1:-}" in
    "--help"|"-h")
        echo "TrustAI Phase 3 Setup Script"
        echo
        echo "Usage: $0 [options]"
        echo
        echo "Options:"
        echo "  --help, -h     Show this help message"
        echo "  --verify       Only verify deployment"
        echo "  --cleanup      Clean up and remove all services"
        echo
        exit 0
        ;;
    "--verify")
        verify_deployment
        exit $?
        ;;
    "--cleanup")
        log "Cleaning up Phase 3 deployment..."
        cd "$PROJECT_ROOT"
        docker-compose -f phase3-config.yaml down -v
        docker-compose -f phase3-config.yaml rm -f
        log "Phase 3 cleanup completed."
        exit 0
        ;;
    *)
        main
        ;;
esac