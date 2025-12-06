<?php
/**
 * TrustAI Enhanced API Gateway Configuration
 * Routes all TrustAI traffic through Fusio with intelligent routing
 */

namespace TrustAI\Gateway;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use Fusio\Engine\ResponseInterface;
use Fusio\Engine\ActionInterface;

class GatewayConfiguration extends ActionAbstract implements ActionInterface
{
    public function execute(RequestInterface $request, ContextInterface $context, ResponseInterface $response)
    {
        $method = $request->getMethod();
        $path = $request->getUri()->getPath();
        $tenantId = $this->getTenantId($request);
        
        // Route configuration based on path patterns
        $routingRules = $this->getRoutingRules();
        $targetService = $this->resolveRoute($path, $routingRules);
        
        // Load balancing configuration
        $loadBalancer = $this->getLoadBalancerConfig();
        $targetInstance = $this->selectInstance($targetService, $loadBalancer, $tenantId);
        
        // Circuit breaker configuration
        $circuitBreaker = $this->getCircuitBreakerConfig($targetService);
        
        // Rate limiting at gateway level
        $rateLimitConfig = $this->getGatewayRateLimitConfig($tenantId);
        
        // Security policies
        $securityConfig = $this->getSecurityConfig($path, $method);
        
        $config = [
            'gateway' => [
                'routing' => [
                    'target_service' => $targetService,
                    'target_instance' => $targetInstance,
                    'load_balancer' => $loadBalancer,
                    'circuit_breaker' => $circuitBreaker
                ],
                'rate_limiting' => $rateLimitConfig,
                'security' => $securityConfig,
                'monitoring' => [
                    'trace_requests' => true,
                    'log_headers' => true,
                    'performance_metrics' => true
                ]
            ],
            'trustai' => [
                'tenant_id' => $tenantId,
                'industry_context' => $this->getIndustryContext($path),
                'compliance_level' => $this->getComplianceLevel($path),
                'data_classification' => $this->getDataClassification($path)
            ]
        ];
        
        return $response->build(200, [], $config);
    }
    
    private function getRoutingRules(): array
    {
        return [
            // Healthcare routing
            'healthcare' => [
                'patterns' => [
                    '/api/v1/healthcare/*',
                    '/api/v1/medical/*',
                    '/api/v1/hipaa/*'
                ],
                'services' => [
                    'primary' => 'trustai-healthcare-service',
                    'fallback' => 'trustai-core-service'
                ],
                'priority' => 1
            ],
            // Financial routing
            'financial' => [
                'patterns' => [
                    '/api/v1/financial/*',
                    '/api/v1/fraud/*',
                    '/api/v1/compliance/*'
                ],
                'services' => [
                    'primary' => 'trustai-financial-service',
                    'fallback' => 'trustai-core-service'
                ],
                'priority' => 1
            ],
            // Core services routing
            'core' => [
                'patterns' => [
                    '/api/v1/tenant/*',
                    '/api/v1/billing/*',
                    '/api/v1/auth/*',
                    '/api/v1/user/*'
                ],
                'services' => [
                    'primary' => 'trustai-core-service',
                    'fallback' => 'trustai-fallback-service'
                ],
                'priority' => 2
            ],
            // Analytics routing
            'analytics' => [
                'patterns' => [
                    '/api/v1/analytics/*',
                    '/api/v1/metrics/*',
                    '/api/v1/reports/*'
                ],
                'services' => [
                    'primary' => 'trustai-analytics-service',
                    'fallback' => 'trustai-core-service'
                ],
                'priority' => 3
            ],
            // Default routing
            'default' => [
                'patterns' => ['/*'],
                'services' => [
                    'primary' => 'trustai-core-service'
                ],
                'priority' => 10
            ]
        ];
    }
    
    private function resolveRoute(string $path, array $routingRules): string
    {
        foreach ($routingRules as $service => $config) {
            foreach ($config['patterns'] as $pattern) {
                if (fnmatch($pattern, $path)) {
                    return $config['services']['primary'];
                }
            }
        }
        return $routingRules['default']['services']['primary'];
    }
    
    private function getLoadBalancerConfig(): array
    {
        return [
            'strategy' => 'weighted_round_robin',
            'health_check' => [
                'enabled' => true,
                'interval' => '30s',
                'timeout' => '5s',
                'path' => '/health'
            ],
            'weights' => [
                'trustai-core-service-1' => 70,
                'trustai-core-service-2' => 30
            ],
            'sticky_sessions' => true,
            'session_affinity' => 'tenant_based'
        ];
    }
    
    private function selectInstance(string $service, array $loadBalancer, string $tenantId): string
    {
        // Simple round-robin based on tenant ID for demo
        $hash = crc32($tenantId) % 2;
        return $service . '-' . ($hash + 1);
    }
    
    private function getCircuitBreakerConfig(string $service): array
    {
        return [
            'enabled' => true,
            'failure_threshold' => 5,
            'timeout' => '60s',
            'recovery_timeout' => '30s',
            'half_open_max_calls' => 3,
            'services' => [
                'trustai-healthcare-service' => [
                    'failure_threshold' => 3,
                    'timeout' => '30s'
                ],
                'trustai-financial-service' => [
                    'failure_threshold' => 2,
                    'timeout' => '45s'
                ]
            ]
        ];
    }
    
    private function getGatewayRateLimitConfig(string $tenantId): array
    {
        // Load tenant-specific rate limits from database
        return [
            'enabled' => true,
            'global' => [
                'requests_per_minute' => 1000,
                'requests_per_hour' => 50000
            ],
            'by_tier' => [
                'FREE' => ['requests_per_minute' => 100, 'requests_per_hour' => 5000],
                'STARTER' => ['requests_per_minute' => 500, 'requests_per_hour' => 25000],
                'PROFESSIONAL' => ['requests_per_minute' => 1000, 'requests_per_hour' => 50000],
                'ENTERPRISE' => ['requests_per_minute' => 5000, 'requests_per_hour' => 250000],
                'CUSTOM' => ['requests_per_minute' => 10000, 'requests_per_hour' => 500000]
            ]
        ];
    }
    
    private function getSecurityConfig(string $path, string $method): array
    {
        $securityLevel = $this->determineSecurityLevel($path);
        
        return [
            'level' => $securityLevel,
            'required_headers' => [
                'X-API-Key' => true,
                'X-Tenant-ID' => true,
                'User-Agent' => true
            ],
            'ssl_required' => in_array($securityLevel, ['HIGH', 'CRITICAL']),
            'ip_whitelist' => $this->getIPWhitelist($path),
            'content_type_validation' => true,
            'payload_size_limit' => $this->getPayloadLimit($path),
            'allowed_methods' => $this->getAllowedMethods($path),
            'cors_policy' => $this->getCORSConfig($path)
        ];
    }
    
    private function determineSecurityLevel(string $path): string
    {
        if (strpos($path, '/financial/') !== false || strpos($path, '/compliance/') !== false) {
            return 'CRITICAL';
        }
        if (strpos($path, '/healthcare/') !== false || strpos($path, '/patient/') !== false) {
            return 'HIGH';
        }
        if (strpos($path, '/analytics/') !== false || strpos($path, '/reports/') !== false) {
            return 'MEDIUM';
        }
        return 'STANDARD';
    }
    
    private function getIPWhitelist(string $path): array
    {
        // Return IP whitelist based on path security requirements
        if (strpos($path, '/financial/') !== false) {
            return [
                '192.168.1.0/24', // Internal financial network
                '10.0.0.0/8'      // Internal networks
            ];
        }
        return []; // No restriction
    }
    
    private function getPayloadLimit(string $path): int
    {
        if (strpos($path, '/upload/') !== false || strpos($path, '/media/') !== false) {
            return 100 * 1024 * 1024; // 100MB for file uploads
        }
        if (strpos($path, '/analytics/') !== false) {
            return 10 * 1024 * 1024; // 10MB for analytics data
        }
        return 1024 * 1024; // 1MB default
    }
    
    private function getAllowedMethods(string $path): array
    {
        if (strpos($path, '/upload/') !== false) {
            return ['POST', 'PUT'];
        }
        if (strpos($path, '/read-only/') !== false) {
            return ['GET'];
        }
        return ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'];
    }
    
    private function getCORSConfig(string $path): array
    {
        return [
            'enabled' => true,
            'allowed_origins' => ['*'],
            'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
            'allowed_headers' => ['Content-Type', 'Authorization', 'X-API-Key'],
            'max_age' => 86400
        ];
    }
    
    private function getTenantId(RequestInterface $request): string
    {
        // Extract tenant ID from API key or custom header
        $apiKey = $request->getHeader('X-API-Key');
        if ($apiKey) {
            return $this->extractTenantIdFromApiKey($apiKey);
        }
        
        // Fallback to tenant header
        $tenantId = $request->getHeader('X-Tenant-ID');
        return $tenantId ?: 'default';
    }
    
    private function extractTenantIdFromApiKey(string $apiKey): string
    {
        // Simple implementation - extract tenant ID from API key format
        // In production, this would query the database
        $parts = explode('-', $apiKey);
        return $parts[0] ?? 'default';
    }
    
    private function getIndustryContext(string $path): string
    {
        if (strpos($path, '/healthcare/') !== false || strpos($path, '/medical/') !== false) {
            return 'healthcare';
        }
        if (strpos($path, '/financial/') !== false || strpos($path, '/fraud/') !== false) {
            return 'financial';
        }
        if (strpos($path, '/legal/') !== false) {
            return 'legal';
        }
        if (strpos($path, '/government/') !== false) {
            return 'government';
        }
        if (strpos($path, '/research/') !== false) {
            return 'research';
        }
        return 'general';
    }
    
    private function getComplianceLevel(string $path): string
    {
        if (strpos($path, '/hipaa/') !== false) {
            return 'HIPAA';
        }
        if (strpos($path, '/finra/') !== false || strpos($path, '/financial/') !== false) {
            return 'FINRA';
        }
        if (strpos($path, '/gdpr/') !== false) {
            return 'GDPR';
        }
        if (strpos($path, '/fedramp/') !== false || strpos($path, '/government/') !== false) {
            return 'FEDRAMP';
        }
        return 'GENERAL';
    }
    
    private function getDataClassification(string $path): string
    {
        if (strpos($path, '/pii/') !== false || strpos($path, '/personal/') !== false) {
            return 'PII';
        }
        if (strpos($path, '/financial/') !== false) {
            return 'FINANCIAL';
        }
        if (strpos($path, '/health/') !== false) {
            return 'HEALTH';
        }
        if (strpos($path, '/confidential/') !== false) {
            return 'CONFIDENTIAL';
        }
        return 'PUBLIC';
    }
}