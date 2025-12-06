-- TrustAI Fusio Database Schema
-- Database setup for Fusio integration with TrustAI platform

-- Create Fusio database if not exists
CREATE DATABASE IF NOT EXISTS trustai_fusio;
USE trustai_fusio;

-- TrustAI Tenant Mapping Table
-- Maps Fusio apps to TrustAI tenants
CREATE TABLE trustai_tenants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(255) UNIQUE NOT NULL,
    tenant_name VARCHAR(255) NOT NULL,
    industry_type VARCHAR(100) NOT NULL,
    subscription_tier VARCHAR(50) NOT NULL,
    status ENUM('active', 'suspended', 'trial', 'cancelled') DEFAULT 'active',
    api_quota INT DEFAULT 1000,
    api_usage INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_industry_type (industry_type),
    INDEX idx_status (status)
);

-- TrustAI API Key Management
-- Extends Fusio app authentication with TrustAI-specific keys
CREATE TABLE trustai_api_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    app_id INT,
    tenant_id VARCHAR(255) NOT NULL,
    key_name VARCHAR(255) NOT NULL,
    api_key VARCHAR(255) UNIQUE NOT NULL,
    hashed_key VARCHAR(255) NOT NULL,
    permissions JSON,
    rate_limit INT DEFAULT 1000,
    quota INT DEFAULT 10000,
    usage_count INT DEFAULT 0,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (app_id) REFERENCES fusio_app(id) ON DELETE CASCADE,
    INDEX idx_api_key (api_key),
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_is_active (is_active)
);

-- TrustAI Industry Actions Registry
-- Maps Fusio actions to TrustAI industry modules
CREATE TABLE trustai_actions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    action_id INT UNIQUE,
    tenant_id VARCHAR(255) NOT NULL,
    industry_type VARCHAR(100) NOT NULL,
    workflow_type VARCHAR(100) NOT NULL,
    module_url VARCHAR(500) NOT NULL,
    required_permissions JSON,
    rate_limit_per_minute INT DEFAULT 60,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (action_id) REFERENCES fusio_action(id) ON DELETE CASCADE,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_industry_type (industry_type),
    INDEX idx_workflow_type (workflow_type)
);

-- TrustAI Usage Analytics
-- Tracks API usage for billing and analytics
CREATE TABLE trustai_usage (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(255) NOT NULL,
    app_id INT,
    api_key_id INT,
    endpoint VARCHAR(255) NOT NULL,
    method VARCHAR(10) NOT NULL,
    industry_type VARCHAR(100),
    workflow_type VARCHAR(100),
    response_status INT,
    response_time_ms INT,
    bytes_sent INT,
    bytes_received INT,
    cost_credits DECIMAL(10,4) DEFAULT 0,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (app_id) REFERENCES fusio_app(id),
    FOREIGN KEY (api_key_id) REFERENCES trustai_api_keys(id),
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_timestamp (timestamp),
    INDEX idx_endpoint (endpoint),
    INDEX idx_industry_type (industry_type)
);

-- TrustAI Compliance Audit Trail
-- Logs all compliance-related activities
CREATE TABLE trustai_compliance_audit (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(255) NOT NULL,
    compliance_framework VARCHAR(100) NOT NULL,
    action_type VARCHAR(100) NOT NULL,
    resource_type VARCHAR(100),
    resource_id VARCHAR(255),
    status ENUM('compliant', 'non_compliant', 'pending') NOT NULL,
    details JSON,
    auditor_id VARCHAR(255),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_compliance_framework (compliance_framework),
    INDEX idx_timestamp (timestamp),
    INDEX idx_status (status)
);

-- TrustAI Subscription Tiers
-- Defines available subscription tiers and limits
CREATE TABLE trustai_subscription_tiers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tier_name VARCHAR(50) UNIQUE NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    monthly_price DECIMAL(10,2) NOT NULL,
    api_calls_per_month INT NOT NULL,
    storage_gb INT DEFAULT 0,
    compute_hours INT DEFAULT 0,
    custom_models INT DEFAULT 0,
    features JSON,
    compliance_frameworks JSON,
    support_level VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tier_name (tier_name)
);

-- TrustAI Billing Events
-- Tracks billing events for subscription management
CREATE TABLE trustai_billing_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id VARCHAR(255) NOT NULL,
    event_type ENUM('subscription_created', 'subscription_updated', 'payment_succeeded', 'payment_failed', 'quota_exceeded', 'usage_charged') NOT NULL,
    amount DECIMAL(10,2),
    currency VARCHAR(3) DEFAULT 'USD',
    stripe_event_id VARCHAR(255),
    details JSON,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_id (tenant_id),
    INDEX idx_event_type (event_type),
    INDEX idx_timestamp (timestamp)
);

-- Insert default subscription tiers
INSERT INTO trustai_subscription_tiers (tier_name, display_name, monthly_price, api_calls_per_month, storage_gb, compute_hours, custom_models, features, compliance_frameworks, support_level) VALUES
('starter', 'Starter', 99.00, 10000, 10, 5, 1, '["basic_ai", "standard_support", "email_support"]', '["GDPR"]', 'email'),
('professional', 'Professional', 299.00, 50000, 50, 25, 5, '["advanced_ai", "priority_support", "api_webhooks", "custom_integrations"]', '["GDPR", "SOC2"]', 'priority'),
('enterprise', 'Enterprise', 999.00, 250000, 200, 100, 20, '["enterprise_ai", "24_7_support", "dedicated_manager", "custom_deployment"]', '["GDPR", "SOC2", "HIPAA"]', '24_7'),
('government', 'Government', 1999.00, 500000, 500, 200, 50, '["government_ai", "dedicated_support", "on_prem_deployment", "security_clearance"]', '["GDPR", "SOC2", "HIPAA", "FedRAMP"]', 'dedicated'),
('custom', 'Custom', 0.00, 0, 0, 0, 0, '["unlimited", "custom_features", "enterprise_support"]', '["GDPR", "SOC2", "HIPAA", "FedRAMP", "FINRA"]', 'enterprise');

-- Create TrustAI-specific Fusio configuration
INSERT INTO fusio_routes (id, app_id, path, controller, methods, config) VALUES
(1000, 1, '/healthcare/', 'App\Action\TrustAI\HealthcareAction', '["GET", "POST"]', '{"industry": "healthcare", "rate_limit": 60}'),
(1001, 1, '/financial/', 'App\Action\TrustAI\FinancialAction', '["GET", "POST"]', '{"industry": "financial", "rate_limit": 60}'),
(1002, 1, '/legal/', 'App\Action\TrustAI\LegalAction', '["GET", "POST"]', '{"industry": "legal", "rate_limit": 60}'),
(1003, 1, '/government/', 'App\Action\TrustAI\GovernmentAction', '["GET", "POST"]', '{"industry": "government", "rate_limit": 30}'),
(1004, 1, '/research/', 'App\Action\TrustAI\ResearchAction', '["GET", "POST"]', '{"industry": "research", "rate_limit": 60}'),
(1005, 1, '/tenant/', 'App\Action\TrustAI\TenantAction', '["GET", "POST", "PUT", "DELETE"]', '{"tenant_management": true, "rate_limit": 30}'),
(1006, 1, '/billing/', 'App\Action\TrustAI\BillingAction', '["GET", "POST"]', '{"billing_management": true, "rate_limit": 20}'),
(1007, 1, '/compliance/', 'App\Action\TrustAI\ComplianceAction', '["GET", "POST"]', '{"compliance_checking": true, "rate_limit": 40}');

-- Update Fusio app scopes for TrustAI
UPDATE fusio_scope SET scopes = JSON_ARRAY('tenant:read', 'tenant:write', 'healthcare:read', 'healthcare:write', 'financial:read', 'financial:write', 'legal:read', 'legal:write', 'government:read', 'government:write', 'research:read', 'research:write', 'billing:read', 'compliance:read') WHERE name = 'default';

COMMIT;