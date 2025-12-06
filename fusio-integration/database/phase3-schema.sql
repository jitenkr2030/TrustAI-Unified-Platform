-- TrustAI Phase 3: Monetization Database Schema
-- Comprehensive schema for all monetization features
-- Author: TrustAI Platform
-- Version: 3.0.0

-- Enable foreign key constraints
SET FOREIGN_KEY_CHECKS = 1;

-- Create database if not exists
CREATE DATABASE IF NOT EXISTS trustai_fusio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE trustai_fusio;

-- =============================================================================
-- USAGE TRACKING TABLES
-- =============================================================================

-- Usage billing tracking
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
    INDEX idx_endpoint_date (endpoint, created_at),
    INDEX idx_tenant_endpoint (tenant_id, endpoint),
    INDEX idx_cost_date (cost, created_at)
);

-- Usage alerts for threshold monitoring
CREATE TABLE IF NOT EXISTS usage_alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    metric VARCHAR(50) NOT NULL,
    current_value DECIMAL(10,2) NOT NULL,
    limit_value DECIMAL(10,2) NOT NULL,
    percentage DECIMAL(5,2) NOT NULL,
    severity ENUM('warning', 'critical') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    INDEX idx_tenant_metric (tenant_id, metric),
    INDEX idx_severity_date (severity, created_at),
    INDEX idx_unresolved (resolved_at)
);

-- =============================================================================
-- SUBSCRIPTION AND BILLING TABLES
-- =============================================================================

-- Subscription plans configuration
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
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tier_status (tier_name, status),
    INDEX idx_price (monthly_price),
    INDEX idx_active (status)
);

-- Subscription tiers with limits and features
CREATE TABLE IF NOT EXISTS subscription_tiers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tier_name VARCHAR(50) NOT NULL UNIQUE,
    tier_display_name VARCHAR(100) NOT NULL,
    tier_level INT NOT NULL,
    monthly_price DECIMAL(10,2) NOT NULL,
    yearly_price DECIMAL(10,2),
    monthly_request_limit INT,
    daily_request_limit INT,
    hourly_request_limit INT,
    monthly_cost_limit DECIMAL(10,2),
    daily_cost_limit DECIMAL(10,2),
    storage_limit_gb INT,
    concurrent_request_limit INT,
    api_rate_limit INT,
    features JSON,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tier_level (tier_level),
    INDEX idx_price_range (monthly_price, yearly_price),
    INDEX idx_limits (monthly_request_limit, monthly_cost_limit),
    INDEX idx_status (status)
);

-- Invoice management
CREATE TABLE IF NOT EXISTS invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    subscription_id VARCHAR(100),
    billing_cycle VARCHAR(20) NOT NULL,
    base_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    usage_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    status ENUM('pending', 'paid', 'failed', 'refunded', 'cancelled') DEFAULT 'pending',
    due_date DATE,
    paid_at TIMESTAMP NULL,
    failed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tenant_cycle (tenant_id, billing_cycle),
    INDEX idx_status_date (status, created_at),
    INDEX idx_due_date (due_date),
    INDEX idx_total_amount (total_amount),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Invoice line items for detailed billing
CREATE TABLE IF NOT EXISTS invoice_line_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT NOT NULL,
    description TEXT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    metadata JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    INDEX idx_invoice (invoice_id)
);

-- Payment transactions
CREATE TABLE IF NOT EXISTS payment_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    invoice_id INT,
    transaction_id VARCHAR(255) NOT NULL,
    gateway VARCHAR(50) NOT NULL,
    gateway_transaction_id VARCHAR(255),
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    status ENUM('pending', 'processing', 'succeeded', 'failed', 'cancelled', 'refunded') NOT NULL,
    payment_method VARCHAR(100),
    gateway_response JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tenant (tenant_id),
    INDEX idx_transaction_id (transaction_id),
    INDEX idx_gateway (gateway),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
);

-- =============================================================================
-- PARTNER PROGRAM TABLES
-- =============================================================================

-- Partner management
CREATE TABLE IF NOT EXISTS partners (
    id VARCHAR(50) PRIMARY KEY,
    company_name VARCHAR(255) NOT NULL,
    contact_email VARCHAR(255) NOT NULL UNIQUE,
    contact_name VARCHAR(255) NOT NULL,
    website VARCHAR(255),
    partner_type ENUM('technology', 'reseller', 'integration', 'marketplace') NOT NULL,
    business_category VARCHAR(100),
    revenue_model ENUM('subscription', 'usage', 'one_time', 'hybrid') NOT NULL,
    target_market VARCHAR(255),
    integration_requirements TEXT,
    expected_monthly_volume DECIMAL(15,2),
    revenue_share_rate DECIMAL(5,2) DEFAULT 70.00,
    status ENUM('pending', 'active', 'suspended', 'rejected', 'inactive') DEFAULT 'pending',
    verification_level ENUM('basic', 'verified', 'enterprise') DEFAULT 'basic',
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    verification_date TIMESTAMP NULL,
    activation_date TIMESTAMP NULL,
    last_activity TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status_type (status, partner_type),
    INDEX idx_revenue_share (revenue_share_rate),
    INDEX idx_verification (verification_level),
    INDEX idx_email (contact_email),
    FOREIGN KEY (id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Marketplace applications
CREATE TABLE IF NOT EXISTS marketplace_apps (
    id VARCHAR(50) PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    short_description VARCHAR(500),
    category VARCHAR(100) NOT NULL,
    subcategory VARCHAR(100),
    pricing_model ENUM('free', 'subscription', 'usage_based', 'one_time', 'freemium') NOT NULL,
    price DECIMAL(10,2),
    price_currency VARCHAR(3) DEFAULT 'USD',
    features JSON,
    documentation_url VARCHAR(255),
    support_email VARCHAR(255),
    support_url VARCHAR(255),
    integration_type ENUM('api', 'webhook', 'sdk', 'plugin', 'native') NOT NULL,
    api_spec JSON,
    screenshots JSON,
    demo_url VARCHAR(255),
    source_code_url VARCHAR(255),
    license VARCHAR(100),
    version VARCHAR(50) DEFAULT '1.0.0',
    status ENUM('draft', 'review', 'published', 'rejected', 'suspended', 'archived') DEFAULT 'draft',
    rating DECIMAL(3,2) DEFAULT 0.00,
    rating_count INT DEFAULT 0,
    installation_count INT DEFAULT 0,
    download_count INT DEFAULT 0,
    review_count INT DEFAULT 0,
    featured BOOLEAN DEFAULT FALSE,
    verified BOOLEAN DEFAULT FALSE,
    published_at TIMESTAMP NULL,
    last_updated TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_partner_status (partner_id, status),
    INDEX idx_category_status (category, status),
    INDEX idx_pricing (pricing_model, price),
    INDEX idx_rating (rating DESC, rating_count DESC),
    INDEX idx_featured (featured, status),
    INDEX idx_published (published_at),
    FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
);

-- App installations and usage
CREATE TABLE IF NOT EXISTS app_installations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    app_id VARCHAR(50) NOT NULL,
    tenant_id VARCHAR(50) NOT NULL,
    installation_id VARCHAR(100) NOT NULL,
    version VARCHAR(50),
    config JSON,
    status ENUM('active', 'inactive', 'uninstalled') DEFAULT 'active',
    installed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used TIMESTAMP NULL,
    uninstalled_at TIMESTAMP NULL,
    INDEX idx_app_tenant (app_id, tenant_id),
    INDEX idx_status_date (status, installed_at),
    INDEX idx_installation_id (installation_id),
    FOREIGN KEY (app_id) REFERENCES marketplace_apps(id) ON DELETE CASCADE,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Partner revenue tracking
CREATE TABLE IF NOT EXISTS partner_revenue (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    app_id VARCHAR(50),
    transaction_id VARCHAR(255),
    amount DECIMAL(10,2) NOT NULL,
    platform_fee DECIMAL(10,2) NOT NULL,
    partner_share DECIMAL(10,2) NOT NULL,
    revenue_share_rate DECIMAL(5,2) NOT NULL,
    billing_period VARCHAR(20) NOT NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    status ENUM('pending', 'paid', 'disputed', 'refunded') DEFAULT 'pending',
    payout_date TIMESTAMP NULL,
    payout_method VARCHAR(50),
    payout_reference VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_partner_period (partner_id, billing_period),
    INDEX idx_status_date (status, created_at),
    INDEX idx_app (app_id),
    INDEX idx_payout (payout_date, payout_method),
    FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE,
    FOREIGN KEY (app_id) REFERENCES marketplace_apps(id) ON DELETE SET NULL
);

-- App reviews and ratings
CREATE TABLE IF NOT EXISTS app_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    app_id VARCHAR(50) NOT NULL,
    tenant_id VARCHAR(50) NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    title VARCHAR(255),
    review_text TEXT,
    pros TEXT,
    cons TEXT,
    usage_duration INT, -- days
    verified_purchase BOOLEAN DEFAULT FALSE,
    helpful_votes INT DEFAULT 0,
    total_votes INT DEFAULT 0,
    status ENUM('pending', 'approved', 'rejected', 'spam') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_app_rating (app_id, rating),
    INDEX idx_tenant_app (tenant_id, app_id),
    INDEX idx_status_date (status, created_at),
    FOREIGN KEY (app_id) REFERENCES marketplace_apps(id) ON DELETE CASCADE,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- =============================================================================
-- ENTERPRISE SLA TABLES
-- =============================================================================

-- Enterprise SLA configurations
CREATE TABLE IF NOT EXISTS enterprise_slas (
    id VARCHAR(50) PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    sla_name VARCHAR(255) NOT NULL,
    sla_type ENUM('standard', 'premium', 'enterprise', 'custom') NOT NULL,
    uptime_guarantee VARCHAR(10) NOT NULL,
    response_time_sla INT NOT NULL,
    resolution_time_sla INT NOT NULL,
    availability_hours ENUM('24/7', 'business_hours', 'extended') NOT NULL,
    support_tier ENUM('basic', 'priority', 'dedicated', 'white_glove') NOT NULL,
    penalty_structure JSON,
    reporting_frequency ENUM('daily', 'weekly', 'monthly', 'quarterly') NOT NULL,
    compliance_requirements JSON,
    custom_metrics JSON,
    business_impact_level ENUM('low', 'medium', 'high', 'critical') NOT NULL,
    escalation_procedures JSON,
    monthly_price DECIMAL(10,2) NOT NULL,
    setup_fee DECIMAL(10,2) DEFAULT 0.00,
    status ENUM('active', 'suspended', 'expired', 'pending') DEFAULT 'pending',
    effective_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expiry_date TIMESTAMP NULL,
    auto_renewal BOOLEAN DEFAULT TRUE,
    renewal_notice_days INT DEFAULT 30,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tenant_status (tenant_id, status),
    INDEX idx_type_status (sla_type, status),
    INDEX idx_impact_level (business_impact_level),
    INDEX idx_expiry (expiry_date),
    INDEX idx_price (monthly_price),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- SLA monitoring configuration
CREATE TABLE IF NOT EXISTS sla_monitoring_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sla_id VARCHAR(50) NOT NULL,
    config_name VARCHAR(100) NOT NULL,
    config_data JSON NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sla_id) REFERENCES enterprise_slas(id) ON DELETE CASCADE,
    INDEX idx_sla_active (sla_id, is_active)
);

-- SLA breach tracking
CREATE TABLE IF NOT EXISTS sla_breaches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sla_id VARCHAR(50) NOT NULL,
    breach_type ENUM('uptime', 'response_time', 'resolution_time', 'availability', 'support_response') NOT NULL,
    breach_details JSON NOT NULL,
    severity ENUM('minor', 'major', 'critical', 'total_outage') NOT NULL,
    affected_services JSON,
    affected_duration INT, -- seconds
    penalty_amount DECIMAL(10,2) DEFAULT 0.00,
    penalty_type ENUM('percentage', 'fixed', 'credit') DEFAULT 'percentage',
    detection_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolution_time TIMESTAMP NULL,
    resolved_by VARCHAR(100),
    customer_notified BOOLEAN DEFAULT FALSE,
    incident_report_url VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_sla_date (sla_id, created_at),
    INDEX idx_type_severity (breach_type, severity),
    INDEX idx_unresolved (resolution_time),
    INDEX idx_penalty (penalty_amount, penalty_type),
    FOREIGN KEY (sla_id) REFERENCES enterprise_slas(id) ON DELETE CASCADE
);

-- SLA compliance reporting
CREATE TABLE IF NOT EXISTS sla_compliance_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sla_id VARCHAR(50) NOT NULL,
    report_period VARCHAR(20) NOT NULL, -- YYYY-MM, YYYY-Q1, etc.
    report_type ENUM('daily', 'weekly', 'monthly', 'quarterly') NOT NULL,
    uptime_percentage DECIMAL(5,4),
    avg_response_time DECIMAL(10,2),
    avg_resolution_time DECIMAL(10,2),
    total_requests INT DEFAULT 0,
    successful_requests INT DEFAULT 0,
    failed_requests INT DEFAULT 0,
    breach_count INT DEFAULT 0,
    compliance_score DECIMAL(5,2),
    report_data JSON,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    INDEX idx_sla_period (sla_id, report_period),
    INDEX idx_report_type (report_type),
    INDEX idx_compliance_score (compliance_score),
    FOREIGN KEY (sla_id) REFERENCES enterprise_slas(id) ON DELETE CASCADE
);

-- =============================================================================
-- NOTIFICATION AND ACTIVITY TABLES
-- =============================================================================

-- Notification system
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    type VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    data JSON,
    priority ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
    channels JSON, -- email, sms, slack, webhook
    status ENUM('pending', 'sent', 'delivered', 'failed', 'cancelled') DEFAULT 'pending',
    sent_at TIMESTAMP NULL,
    delivered_at TIMESTAMP NULL,
    read_at TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_type (tenant_id, type),
    INDEX idx_status_date (status, created_at),
    INDEX idx_priority (priority),
    INDEX idx_unread (read_at),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Billing events for audit trail
CREATE TABLE IF NOT EXISTS billing_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    event_type VARCHAR(50) NOT NULL,
    event_category ENUM('subscription', 'payment', 'usage', 'refund', 'adjustment') NOT NULL,
    event_data JSON NOT NULL,
    amount DECIMAL(10,2),
    currency VARCHAR(3) DEFAULT 'USD',
    user_id VARCHAR(50),
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_type (tenant_id, event_type),
    INDEX idx_category_date (event_category, created_at),
    INDEX idx_amount (amount),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Billing errors and failures
CREATE TABLE IF NOT EXISTS billing_errors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    error_type VARCHAR(50) NOT NULL,
    error_category ENUM('payment', 'subscription', 'usage', 'system') NOT NULL,
    error_message TEXT NOT NULL,
    error_code VARCHAR(20),
    gateway VARCHAR(50),
    gateway_error_code VARCHAR(50),
    retry_count INT DEFAULT 0,
    max_retries INT DEFAULT 3,
    resolved BOOLEAN DEFAULT FALSE,
    resolution_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    INDEX idx_tenant_date (tenant_id, created_at),
    INDEX idx_error_type (error_type, error_category),
    INDEX idx_unresolved (resolved),
    INDEX idx_gateway (gateway),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Tier change history
CREATE TABLE IF NOT EXISTS tier_change_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    from_tier VARCHAR(50),
    to_tier VARCHAR(50) NOT NULL,
    change_type ENUM('upgrade', 'downgrade', 'manual', 'automated', 'expired') NOT NULL,
    reason VARCHAR(255),
    trigger_event ENUM('manual', 'usage_limit', 'payment_failure', 'upgrade_request', 'plan_change') NOT NULL,
    proration_amount DECIMAL(10,2) DEFAULT 0.00,
    effective_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    requested_by VARCHAR(50),
    approved_by VARCHAR(50),
    change_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_date (tenant_id, created_at),
    INDEX idx_change_type (change_type, effective_date),
    INDEX idx_tier_transition (from_tier, to_tier),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    FOREIGN KEY (from_tier) REFERENCES subscription_tiers(tier_name) ON DELETE SET NULL,
    FOREIGN KEY (to_tier) REFERENCES subscription_tiers(tier_name) ON DELETE CASCADE
);

-- =============================================================================
-- ACCESS CONTROL AND AUDIT TABLES
-- =============================================================================

-- API access logging
CREATE TABLE IF NOT EXISTS access_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    feature VARCHAR(100),
    endpoint VARCHAR(255),
    action VARCHAR(50),
    access_granted BOOLEAN NOT NULL,
    reason VARCHAR(255),
    user_id VARCHAR(50),
    ip_address VARCHAR(45),
    user_agent TEXT,
    request_size INT,
    response_size INT,
    response_time DECIMAL(10,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_feature (tenant_id, feature),
    INDEX idx_granted_date (access_granted, created_at),
    INDEX idx_endpoint_date (endpoint, created_at),
    INDEX idx_ip_date (ip_address, created_at),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- Partner activity logging
CREATE TABLE IF NOT EXISTS partner_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    activity_type VARCHAR(50) NOT NULL,
    activity_category ENUM('app_management', 'revenue', 'account', 'integration', 'support') NOT NULL,
    activity_data JSON,
    severity ENUM('info', 'warning', 'error', 'critical') DEFAULT 'info',
    user_id VARCHAR(50),
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_partner_type (partner_id, activity_type),
    INDEX idx_category_date (activity_category, created_at),
    INDEX idx_severity (severity),
    FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
);

-- SLA activity logging
CREATE TABLE IF NOT EXISTS sla_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    sla_id VARCHAR(50) NOT NULL,
    activity_type VARCHAR(50) NOT NULL,
    activity_data JSON,
    user_id VARCHAR(50),
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_sla (tenant_id, sla_id),
    INDEX idx_activity_type (activity_type),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    FOREIGN KEY (sla_id) REFERENCES enterprise_slas(id) ON DELETE CASCADE
);

-- =============================================================================
-- REFERENCE AND CONFIGURATION TABLES
-- =============================================================================

-- Endpoint pricing configuration
CREATE TABLE IF NOT EXISTS endpoint_pricing (
    id INT AUTO_INCREMENT PRIMARY KEY,
    endpoint_pattern VARCHAR(255) NOT NULL,
    endpoint_type ENUM('exact', 'prefix', 'regex') DEFAULT 'prefix',
    base_cost DECIMAL(10,6) NOT NULL DEFAULT 0.001000,
    cost_per_kb DECIMAL(10,6) NOT NULL DEFAULT 0.000100,
    cost_per_second DECIMAL(10,6) NOT NULL DEFAULT 0.010000,
    min_cost DECIMAL(10,6) DEFAULT 0.000001,
    max_cost DECIMAL(10,6),
    priority INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_endpoint_pattern (endpoint_pattern),
    INDEX idx_priority_active (priority, is_active),
    INDEX idx_active (is_active)
);

-- Tier feature requirements
CREATE TABLE IF NOT EXISTS tier_feature_requirements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    feature_name VARCHAR(100) NOT NULL,
    tier_name VARCHAR(50) NOT NULL,
    required_tier_level INT NOT NULL,
    is_restricted BOOLEAN DEFAULT FALSE,
    restriction_reason VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_feature_tier (feature_name, tier_name),
    INDEX idx_tier_level (tier_name, required_tier_level),
    FOREIGN KEY (tier_name) REFERENCES subscription_tiers(tier_name) ON DELETE CASCADE
);

-- Endpoint tier requirements
CREATE TABLE IF NOT EXISTS endpoint_tier_requirements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    endpoint_pattern VARCHAR(255) NOT NULL,
    endpoint_type ENUM('exact', 'prefix', 'regex') DEFAULT 'prefix',
    tier_name VARCHAR(50) NOT NULL,
    required_tier_level INT NOT NULL,
    is_restricted BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_endpoint_pattern (endpoint_pattern),
    INDEX idx_tier_level (tier_name, required_tier_level),
    FOREIGN KEY (tier_name) REFERENCES subscription_tiers(tier_name) ON DELETE CASCADE
);

-- White label configurations
CREATE TABLE IF NOT EXISTS white_label_configs (
    id VARCHAR(50) PRIMARY KEY,
    partner_id VARCHAR(50) NOT NULL,
    config_name VARCHAR(100) NOT NULL,
    brand_name VARCHAR(255) NOT NULL,
    custom_domain VARCHAR(255),
    logo_url VARCHAR(255),
    favicon_url VARCHAR(255),
    color_scheme JSON,
    custom_css TEXT,
    custom_features JSON,
    branding_guidelines JSON,
    status ENUM('pending', 'active', 'suspended', 'rejected') DEFAULT 'pending',
    approval_date TIMESTAMP NULL,
    expiry_date TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_partner_status (partner_id, status),
    INDEX idx_custom_domain (custom_domain),
    FOREIGN KEY (partner_id) REFERENCES partners(id) ON DELETE CASCADE
);

-- =============================================================================
-- SYSTEM METADATA TABLES
-- =============================================================================

-- System configuration
CREATE TABLE IF NOT EXISTS system_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT,
    config_type ENUM('string', 'integer', 'float', 'boolean', 'json') DEFAULT 'string',
    description TEXT,
    is_encrypted BOOLEAN DEFAULT FALSE,
    is_public BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_config_key (config_key),
    INDEX idx_public (is_public)
);

-- Database migration tracking
CREATE TABLE IF NOT EXISTS schema_migrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    execution_time DECIMAL(10,3),
    success BOOLEAN DEFAULT TRUE,
    error_message TEXT
);

-- =============================================================================
-- INDEXES FOR PERFORMANCE OPTIMIZATION
-- =============================================================================

-- Additional composite indexes for better query performance
CREATE INDEX idx_tenant_created_desc ON usage_billing(tenant_id, created_at DESC);
CREATE INDEX idx_invoice_tenant_status ON invoices(tenant_id, status, created_at DESC);
CREATE INDEX idx_payment_tenant_status ON payment_transactions(tenant_id, status, created_at DESC);
CREATE INDEX idx_partner_status_date ON partners(status, registration_date DESC);
CREATE INDEX idx_app_partner_status ON marketplace_apps(partner_id, status, created_at DESC);
CREATE INDEX idx_sla_tenant_active ON enterprise_slas(tenant_id, status, effective_date);
CREATE INDEX idx_breach_sla_date ON sla_breaches(sla_id, created_at DESC);
CREATE INDEX idx_notification_tenant_unread ON notifications(tenant_id, read_at, created_at DESC);
CREATE INDEX idx_access_tenant_endpoint ON access_log(tenant_id, endpoint, created_at DESC);

-- =============================================================================
-- INITIAL DATA INSERTS
-- =============================================================================

-- Insert default subscription tiers
INSERT INTO subscription_tiers (tier_name, tier_display_name, tier_level, monthly_price, yearly_price, monthly_request_limit, daily_request_limit, hourly_request_limit, monthly_cost_limit, daily_cost_limit, storage_limit_gb, concurrent_request_limit, api_rate_limit, features, status) VALUES
('free', 'Free Tier', 1, 0.00, 0.00, 1000, 50, 10, 10.00, 1.00, 1, 5, 10, '{"api_calls": true, "basic_analytics": true, "community_support": true, "storage": "1GB", "concurrent_requests": 5}', 'active'),
('basic', 'Basic Tier', 2, 29.00, 290.00, 10000, 500, 50, 100.00, 5.00, 10, 20, 100, '{"api_calls": true, "advanced_analytics": true, "email_support": true, "webhooks": true, "storage": "10GB", "concurrent_requests": 20}', 'active'),
('pro', 'Professional Tier', 3, 99.00, 990.00, 100000, 5000, 500, 1000.00, 50.00, 100, 100, 1000, '{"api_calls": true, "premium_analytics": true, "priority_support": true, "custom_integrations": true, "rate_limit_increase": true, "storage": "100GB", "concurrent_requests": 100}', 'active'),
('enterprise', 'Enterprise Tier', 4, 499.00, 4989.00, 1000000, 50000, 5000, 10000.00, 500.00, 1000, 500, 5000, '{"api_calls": true, "enterprise_analytics": true, "dedicated_support": true, "custom_developments": true, "sla_guarantee": true, "white_label": true, "storage": "1000GB", "concurrent_requests": 500}', 'active'),
('custom', 'Custom Enterprise', 5, 0.00, 0.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '{"unlimited": true, "custom_features": true, "dedicated_infrastructure": true, "custom_sla": true, "storage": "unlimited", "concurrent_requests": "unlimited"}', 'active');

-- Insert default subscription plans
INSERT INTO subscription_plans (id, tier_name, tier_display_name, monthly_price, yearly_price, features, status, sort_order) VALUES
('free_plan', 'free', 'Free Plan', 0.00, 0.00, '{"api_calls": 1000, "storage": "1GB", "support": "community", "features": ["basic_analytics", "community_support"]}', 'active', 1),
('basic_monthly', 'basic', 'Basic Monthly', 29.00, 290.00, '{"api_calls": 10000, "storage": "10GB", "support": "email", "features": ["advanced_analytics", "email_support", "webhooks"]}', 'active', 2),
('basic_yearly', 'basic', 'Basic Yearly (2 months free)', 290.00, 290.00, '{"api_calls": 120000, "storage": "120GB", "support": "email", "discount": "2_months_free", "features": ["advanced_analytics", "email_support", "webhooks"]}', 'active', 3),
('pro_monthly', 'pro', 'Pro Monthly', 99.00, 990.00, '{"api_calls": 100000, "storage": "100GB", "support": "priority", "features": ["premium_analytics", "priority_support", "custom_integrations"]}', 'active', 4),
('pro_yearly', 'pro', 'Pro Yearly (2 months free)', 990.00, 990.00, '{"api_calls": 1200000, "storage": "1200GB", "support": "priority", "discount": "2_months_free", "features": ["premium_analytics", "priority_support", "custom_integrations"]}', 'active', 5),
('enterprise_monthly', 'enterprise', 'Enterprise Monthly', 499.00, 4989.00, '{"api_calls": 1000000, "storage": "1000GB", "support": "dedicated", "features": ["enterprise_analytics", "dedicated_support", "custom_developments", "sla_guarantee", "white_label"]}', 'active', 6),
('enterprise_yearly', 'enterprise', 'Enterprise Yearly (2 months free)', 4989.00, 4989.00, '{"api_calls": 12000000, "storage": "12000GB", "support": "dedicated", "discount": "2_months_free", "features": ["enterprise_analytics", "dedicated_support", "custom_developments", "sla_guarantee", "white_label"]}', 'active', 7);

-- Insert endpoint pricing
INSERT INTO endpoint_pricing (endpoint_pattern, endpoint_type, base_cost, cost_per_kb, cost_per_second, min_cost, max_cost, priority, is_active) VALUES
('*', 'prefix', 0.001000, 0.000100, 0.010000, 0.000001, 1.000000, 0, TRUE),
('financial/*', 'prefix', 0.002000, 0.000200, 0.020000, 0.000002, 2.000000, 10, TRUE),
('government/*', 'prefix', 0.005000, 0.000500, 0.050000, 0.000005, 5.000000, 20, TRUE),
('healthcare/*', 'prefix', 0.003000, 0.000300, 0.030000, 0.000003, 3.000000, 15, TRUE),
('legal/*', 'prefix', 0.002500, 0.000250, 0.025000, 0.000002, 2.500000, 12, TRUE),
('research/*', 'prefix', 0.001500, 0.000150, 0.015000, 0.000001, 1.500000, 8, TRUE),
('analytics/*', 'prefix', 0.003500, 0.000350, 0.035000, 0.000003, 3.500000, 14, TRUE),
('ml/*', 'prefix', 0.004000, 0.000400, 0.040000, 0.000004, 4.000000, 16, TRUE);

-- Insert tier feature requirements
INSERT INTO tier_feature_requirements (feature_name, tier_name, required_tier_level, is_restricted) VALUES
('advanced_analytics', 'pro', 3, FALSE),
('premium_analytics', 'pro', 3, FALSE),
('enterprise_analytics', 'enterprise', 4, FALSE),
('custom_integrations', 'pro', 3, FALSE),
('sla_guarantee', 'enterprise', 4, FALSE),
('white_label', 'enterprise', 4, FALSE),
('dedicated_support', 'enterprise', 4, FALSE),
('custom_developments', 'enterprise', 4, FALSE),
('api_rate_limit_increase', 'pro', 3, FALSE),
('priority_support', 'pro', 3, FALSE),
('email_support', 'basic', 2, FALSE),
('community_support', 'free', 1, FALSE);

-- Insert endpoint tier requirements
INSERT INTO endpoint_tier_requirements (endpoint_pattern, endpoint_type, tier_name, required_tier_level, is_restricted) VALUES
('financial/advanced', 'prefix', 'pro', 3, FALSE),
('government/classified', 'prefix', 'enterprise', 4, TRUE),
('healthcare/phi', 'prefix', 'enterprise', 4, TRUE),
('legal/compliance', 'prefix', 'pro', 3, FALSE),
('ml/training', 'prefix', 'enterprise', 4, FALSE),
('analytics/enterprise', 'prefix', 'enterprise', 4, FALSE);

-- Insert system configuration
INSERT INTO system_config (config_key, config_value, config_type, description, is_public) VALUES
('platform_name', 'TrustAI', 'string', 'Platform display name', TRUE),
('platform_version', '3.0.0', 'string', 'Current platform version', TRUE),
('default_currency', 'USD', 'string', 'Default billing currency', TRUE),
('tax_rate', '0.00', 'float', 'Default tax rate', FALSE),
('billing_grace_period', '7', 'integer', 'Billing grace period in days', FALSE),
('max_file_upload_size', '10485760', 'integer', 'Maximum file upload size in bytes', TRUE),
('api_rate_limit_default', '1000', 'integer', 'Default API rate limit per hour', TRUE),
('partner_revenue_share_default', '70.00', 'float', 'Default partner revenue share percentage', FALSE),
('sla_penalty_threshold', '99.00', 'float', 'SLA penalty threshold percentage', FALSE),
('usage_tracking_enabled', 'true', 'boolean', 'Enable usage tracking', FALSE),
('billing_enabled', 'true', 'boolean', 'Enable billing system', FALSE),
('partner_program_enabled', 'true', 'boolean', 'Enable partner program', FALSE),
('enterprise_sla_enabled', 'true', 'boolean', 'Enable enterprise SLA', FALSE);

-- Record schema migration
INSERT INTO schema_migrations (version, description, success) VALUES
('3.0.0', 'Phase 3: Monetization Platform Schema', TRUE);

-- =============================================================================
-- PERFORMANCE OPTIMIZATION
-- =============================================================================

-- Analyze tables for query optimization
ANALYZE TABLE usage_billing;
ANALYZE TABLE invoices;
ANALYZE TABLE payment_transactions;
ANALYZE TABLE partners;
ANALYZE TABLE marketplace_apps;
ANALYZE TABLE enterprise_slas;
ANALYZE TABLE sla_breaches;
ANALYZE TABLE notifications;
ANALYZE TABLE access_log;

-- Update table statistics
OPTIMIZE TABLE usage_billing;
OPTIMIZE TABLE invoices;
OPTIMIZE TABLE payment_transactions;
OPTIMIZE TABLE partners;
OPTIMIZE TABLE marketplace_apps;
OPTIMIZE TABLE enterprise_slas;

-- =============================================================================
-- TRIGGERS FOR AUTOMATION
-- =============================================================================

-- Trigger to update app ratings when reviews are added
DELIMITER //
CREATE TRIGGER update_app_rating_after_review
AFTER INSERT ON app_reviews
FOR EACH ROW
BEGIN
    DECLARE avg_rating DECIMAL(3,2);
    DECLARE rating_count INT;
    
    SELECT AVG(rating), COUNT(*)
    INTO avg_rating, rating_count
    FROM app_reviews
    WHERE app_id = NEW.app_id AND status = 'approved';
    
    UPDATE marketplace_apps
    SET rating = avg_rating, rating_count = rating_count
    WHERE id = NEW.app_id;
END//
DELIMITER ;

-- Trigger to update app installation count
DELIMITER //
CREATE TRIGGER update_app_installation_count
AFTER INSERT ON app_installations
FOR EACH ROW
BEGIN
    IF NEW.status = 'active' THEN
        UPDATE marketplace_apps
        SET installation_count = installation_count + 1
        WHERE id = NEW.app_id;
    END IF;
END//
DELIMITER ;

-- Trigger to update tenant usage when usage is recorded
DELIMITER //
CREATE TRIGGER update_tenant_usage_stats
AFTER INSERT ON usage_billing
FOR EACH ROW
BEGIN
    -- Update daily usage counters
    INSERT INTO tenant_daily_usage (tenant_id, usage_date, request_count, total_cost)
    VALUES (NEW.tenant_id, DATE(NEW.created_at), 1, NEW.cost)
    ON DUPLICATE KEY UPDATE
        request_count = request_count + 1,
        total_cost = total_cost + NEW.cost;
END//
DELIMITER ;

-- Create tenant daily usage table if it doesn't exist
CREATE TABLE IF NOT EXISTS tenant_daily_usage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(50) NOT NULL,
    usage_date DATE NOT NULL,
    request_count INT DEFAULT 0,
    total_cost DECIMAL(10,2) DEFAULT 0.00,
    UNIQUE KEY uk_tenant_date (tenant_id, usage_date),
    INDEX idx_date (usage_date),
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
);

-- =============================================================================
-- VIEWS FOR REPORTING
-- =============================================================================

-- View for current tenant usage summary
CREATE VIEW tenant_usage_summary AS
SELECT 
    t.id as tenant_id,
    t.company_name,
    t.subscription_tier,
    COUNT(ub.id) as total_requests,
    SUM(ub.cost) as total_cost,
    AVG(ub.response_time) as avg_response_time,
    MAX(ub.created_at) as last_usage,
    DATE(MAX(ub.created_at)) as last_usage_date
FROM tenants t
LEFT JOIN usage_billing ub ON t.id = ub.tenant_id
WHERE t.account_status = 'active'
GROUP BY t.id, t.company_name, t.subscription_tier;

-- View for partner revenue summary
CREATE VIEW partner_revenue_summary AS
SELECT 
    p.id as partner_id,
    p.company_name,
    p.partner_type,
    COUNT(DISTINCT ma.id) as total_apps,
    COUNT(DISTINCT ai.id) as total_installations,
    SUM(pr.partner_share) as total_revenue,
    SUM(pr.amount) as gross_revenue,
    AVG(pr.revenue_share_rate) as avg_revenue_share_rate
FROM partners p
LEFT JOIN marketplace_apps ma ON p.id = ma.partner_id
LEFT JOIN app_installations ai ON ma.id = ai.app_id AND ai.status = 'active'
LEFT JOIN partner_revenue pr ON p.id = pr.partner_id
WHERE p.status = 'active'
GROUP BY p.id, p.company_name, p.partner_type;

-- View for SLA compliance summary
CREATE VIEW sla_compliance_summary AS
SELECT 
    es.id as sla_id,
    es.tenant_id,
    t.company_name,
    es.sla_name,
    es.sla_type,
    es.uptime_guarantee,
    COUNT(sb.id) as total_breaches,
    SUM(CASE WHEN sb.severity = 'critical' THEN 1 ELSE 0 END) as critical_breaches,
    AVG(sc.uptime_percentage) as avg_uptime_percentage,
    MIN(sc.compliance_score) as min_compliance_score
FROM enterprise_slas es
JOIN tenants t ON es.tenant_id = t.id
LEFT JOIN sla_breaches sb ON es.id = sb.sla_id
LEFT JOIN sla_compliance_reports sc ON es.id = sc.sla_id
WHERE es.status = 'active'
GROUP BY es.id, es.tenant_id, t.company_name, es.sla_name, es.sla_type, es.uptime_guarantee;

-- =============================================================================
-- SCHEMA MIGRATION COMPLETE
-- =============================================================================

SELECT 'Phase 3 Monetization Database Schema Created Successfully!' as status;