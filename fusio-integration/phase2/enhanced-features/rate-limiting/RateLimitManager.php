<?php
/**
 * TrustAI Enhanced Rate Limiting System
 * Implements usage quotas per tenant with intelligent throttling
 */

namespace TrustAI\RateLimit;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use Fusio\Engine\ResponseInterface;
use Fusio\Engine\ActionInterface;

class RateLimitManager extends ActionAbstract implements ActionInterface
{
    private $db;
    private $redis;
    private $rateLimitConfig;
    
    public function execute(RequestInterface $request, ContextInterface $context, ResponseInterface $response)
    {
        $this->db = $context->getConnector()->getConnection();
        $this->redis = $this->getRedisConnection();
        $this->rateLimitConfig = $this->loadRateLimitConfig();
        
        $action = $request->getUri()->getPath();
        
        switch (true) {
            case preg_match('#^/rate-limit/check$#', $action):
                return $this->checkRateLimit($request, $response);
            case preg_match('#^/rate-limit/usage$#', $action):
                return $this->getUsageStats($request, $response);
            case preg_match('#^/rate-limit/configure$#', $action):
                return $this->configureRateLimit($request, $response);
            case preg_match('#^/rate-limit/reset$#', $action):
                return $this->resetUsage($request, $response);
            case preg_match('#^/rate-limit/alerts$#', $action):
                return $this->manageAlerts($request, $response);
            default:
                return $this->getRateLimitStatus($request, $response);
        }
    }
    
    private function checkRateLimit(RequestInterface $request, ResponseInterface $response)
    {
        $tenantId = $this->getTenantId($request);
        $apiKey = $this->getAPIKey($request);
        $endpoint = $this->getEndpoint($request);
        $method = $request->getMethod();
        
        // Get tenant subscription tier
        $tier = $this->getTenantSubscriptionTier($tenantId);
        
        // Get rate limit rules for this tier
        $rateLimits = $this->getRateLimitsForTier($tier);
        
        // Check multiple time windows
        $checkResults = [];
        
        // Per-minute limit
        $minuteLimit = $rateLimits['per_minute'];
        $minuteUsage = $this->getUsage($tenantId, 'minute');
        $minuteAllowed = $minuteUsage < $minuteLimit;
        $checkResults['minute'] = [
            'allowed' => $minuteAllowed,
            'current' => $minuteUsage,
            'limit' => $minuteLimit,
            'reset_time' => $this->getNextResetTime('minute'),
            'retry_after' => $minuteAllowed ? 0 : 60
        ];
        
        // Per-hour limit
        $hourLimit = $rateLimits['per_hour'];
        $hourUsage = $this->getUsage($tenantId, 'hour');
        $hourAllowed = $hourUsage < $hourLimit;
        $checkResults['hour'] = [
            'allowed' => $hourAllowed,
            'current' => $hourUsage,
            'limit' => $hourLimit,
            'reset_time' => $this->getNextResetTime('hour'),
            'retry_after' => $hourAllowed ? 0 : 3600
        ];
        
        // Per-day limit
        $dayLimit = $rateLimits['per_day'];
        $dayUsage = $this->getUsage($tenantId, 'day');
        $dayAllowed = $dayUsage < $dayLimit;
        $checkResults['day'] = [
            'allowed' => $dayAllowed,
            'current' => $dayUsage,
            'limit' => $dayLimit,
            'reset_time' => $this->getNextResetTime('day'),
            'retry_after' => $dayAllowed ? 0 : 86400
        ];
        
        // Endpoint-specific limits
        $endpointLimit = $this->getEndpointSpecificLimit($tenantId, $endpoint, $method);
        $endpointUsage = $this->getEndpointUsage($tenantId, $endpoint);
        $endpointAllowed = $endpointUsage < $endpointLimit;
        $checkResults['endpoint'] = [
            'allowed' => $endpointAllowed,
            'current' => $endpointUsage,
            'limit' => $endpointLimit,
            'endpoint' => $endpoint,
            'method' => $method
        ];
        
        // Burst protection (per-second limit)
        $burstLimit = $rateLimits['burst_per_second'];
        $burstUsage = $this->getBurstUsage($tenantId);
        $burstAllowed = $burstUsage < $burstLimit;
        $checkResults['burst'] = [
            'allowed' => $burstAllowed,
            'current' => $burstUsage,
            'limit' => $burstLimit,
            'window' => '1 second'
        ];
        
        // Overall decision
        $overallAllowed = $minuteAllowed && $hourAllowed && $dayAllowed && $endpointAllowed && $burstAllowed;
        
        // If request is allowed, increment counters
        if ($overallAllowed) {
            $this->incrementUsage($tenantId, $endpoint, $method);
            $this->recordRequest($tenantId, $apiKey, $endpoint, $method, 200);
        } else {
            $this->recordRequest($tenantId, $apiKey, $endpoint, $method, 429);
        }
        
        // Check for quota breach alerts
        $this->checkQuotaAlerts($tenantId, $checkResults);
        
        // Return rate limit headers
        $headers = $this->generateRateLimitHeaders($checkResults, $tier);
        
        $statusCode = $overallAllowed ? 200 : 429;
        $responseBody = [
            'allowed' => $overallAllowed,
            'tenant_id' => $tenantId,
            'tier' => $tier,
            'checks' => $checkResults,
            'retry_after' => $this->calculateRetryAfter($checkResults)
        ];
        
        if (!$overallAllowed) {
            $responseBody['error'] = 'Rate limit exceeded';
            $responseBody['message'] = 'Too many requests. Please try again later.';
        }
        
        return $response->build($statusCode, $headers, $responseBody);
    }
    
    private function getUsageStats(RequestInterface $request, ResponseInterface $response)
    {
        $tenantId = $this->getTenantId($request);
        $period = $request->getUri()->getQueryParam('period') ?? 'current';
        
        $stats = [
            'tenant_id' => $tenantId,
            'period' => $period,
            'usage' => [
                'minute' => [
                    'current' => $this->getUsage($tenantId, 'minute'),
                    'limit' => $this->getRateLimitForTierAndPeriod($tenantId, 'minute'),
                    'percentage' => $this->getUsagePercentage($tenantId, 'minute')
                ],
                'hour' => [
                    'current' => $this->getUsage($tenantId, 'hour'),
                    'limit' => $this->getRateLimitForTierAndPeriod($tenantId, 'hour'),
                    'percentage' => $this->getUsagePercentage($tenantId, 'hour')
                ],
                'day' => [
                    'current' => $this->getUsage($tenantId, 'day'),
                    'limit' => $this->getRateLimitForTierAndPeriod($tenantId, 'day'),
                    'percentage' => $this->getUsagePercentage($tenantId, 'day')
                ]
            ],
            'endpoint_breakdown' => $this->getEndpointUsageBreakdown($tenantId, $period),
            'time_series' => $this->getUsageTimeSeries($tenantId, $period),
            'projections' => $this->getUsageProjections($tenantId),
            'alerts' => $this->getActiveAlerts($tenantId)
        ];
        
        return $response->build(200, [], $stats);
    }
    
    private function configureRateLimit(RequestInterface $request, ResponseInterface $response)
    {
        $method = $request->getMethod();
        $tenantId = $this->getTenantId($request);
        
        if ($method === 'GET') {
            // Get current configuration
            $config = $this->getTenantRateLimitConfig($tenantId);
            
            return $response->build(200, [], $config);
        }
        
        if ($method === 'POST') {
            // Update configuration
            $data = json_decode($request->getBody(), true);
            
            $config = [
                'per_minute' => $data['per_minute'] ?? null,
                'per_hour' => $data['per_hour'] ?? null,
                'per_day' => $data['per_day'] ?? null,
                'burst_limit' => $data['burst_limit'] ?? null,
                'endpoint_overrides' => $data['endpoint_overrides'] ?? [],
                'whitelist_endpoints' => $data['whitelist_endpoints'] ?? [],
                'custom_rules' => $data['custom_rules'] ?? [],
                'alert_thresholds' => $data['alert_thresholds'] ?? [
                    'warning' => 80,
                    'critical' => 95
                ]
            ];
            
            // Validate configuration
            $validation = $this->validateRateLimitConfig($config, $tenantId);
            if (!$validation['valid']) {
                return $response->build(400, [], [
                    'error' => 'Invalid configuration',
                    'details' => $validation['errors']
                ]);
            }
            
            // Save configuration
            $this->saveRateLimitConfig($tenantId, $config);
            
            // Log configuration change
            $this->logConfigChange($tenantId, $config);
            
            return $response->build(200, [], [
                'message' => 'Rate limit configuration updated successfully',
                'config' => $config
            ]);
        }
        
        return $response->build(405, [], ['error' => 'Method not allowed']);
    }
    
    private function resetUsage(RequestInterface $request, ResponseInterface $response)
    {
        $tenantId = $this->getTenantId($request);
        $period = $request->getUri()->getQueryParam('period') ?? 'all';
        
        // Verify admin permissions
        if (!$this->isAdmin($request)) {
            return $response->build(403, [], ['error' => 'Admin access required']);
        }
        
        $resetCount = 0;
        
        switch ($period) {
            case 'minute':
                $resetCount = $this->resetUsagePeriod($tenantId, 'minute');
                break;
            case 'hour':
                $resetCount = $this->resetUsagePeriod($tenantId, 'hour');
                break;
            case 'day':
                $resetCount = $this->resetUsagePeriod($tenantId, 'day');
                break;
            case 'all':
                $resetCount = $this->resetAllUsage($tenantId);
                break;
        }
        
        $this->logUsageReset($tenantId, $period);
        
        return $response->build(200, [], [
            'message' => "Usage reset successfully for period: $period",
            'records_reset' => $resetCount
        ]);
    }
    
    private function manageAlerts(RequestInterface $request, ResponseInterface $response)
    {
        $method = $request->getMethod();
        $tenantId = $this->getTenantId($request);
        
        if ($method === 'GET') {
            // Get active alerts
            $alerts = $this->getActiveAlerts($tenantId);
            
            return $response->build(200, [], ['alerts' => $alerts]);
        }
        
        if ($method === 'POST') {
            // Create alert rule
            $data = json_decode($request->getBody(), true);
            
            $alert = [
                'alert_id' => $this->generateAlertId(),
                'tenant_id' => $tenantId,
                'type' => $data['type'], // 'threshold', 'spike', 'anomaly'
                'condition' => $data['condition'],
                'threshold' => $data['threshold'],
                'period' => $data['period'],
                'notification_channels' => $data['channels'], // 'email', 'webhook', 'sms'
                'enabled' => true,
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            $this->saveAlertRule($alert);
            
            return $response->build(201, [], $alert);
        }
        
        return $response->build(405, [], ['error' => 'Method not allowed']);
    }
    
    private function getRateLimitStatus(RequestInterface $request, ResponseInterface $response)
    {
        $tenantId = $this->getTenantId($request);
        
        $status = [
            'tenant_id' => $tenantId,
            'tier' => $this->getTenantSubscriptionTier($tenantId),
            'current_limits' => $this->getTenantCurrentLimits($tenantId),
            'usage_summary' => $this->getUsageSummary($tenantId),
            'quota_status' => $this->getQuotaStatus($tenantId),
            'recommendations' => $this->getUpgradeRecommendations($tenantId)
        ];
        
        return $response->build(200, [], $status);
    }
    
    private function getRedisConnection()
    {
        // Return Redis connection for high-performance rate limiting
        // In production, this would connect to actual Redis instance
        return null; // Mock implementation
    }
    
    private function loadRateLimitConfig(): array
    {
        return [
            'tiers' => [
                'FREE' => [
                    'per_minute' => 100,
                    'per_hour' => 5000,
                    'per_day' => 100000,
                    'burst_per_second' => 10,
                    'endpoint_limits' => [
                        '/api/v1/analytics/*' => 50,
                        '/api/v1/upload/*' => 10
                    ]
                ],
                'STARTER' => [
                    'per_minute' => 500,
                    'per_hour' => 25000,
                    'per_day' => 500000,
                    'burst_per_second' => 25,
                    'endpoint_limits' => [
                        '/api/v1/analytics/*' => 250,
                        '/api/v1/upload/*' => 50
                    ]
                ],
                'PROFESSIONAL' => [
                    'per_minute' => 1000,
                    'per_hour' => 50000,
                    'per_day' => 1000000,
                    'burst_per_second' => 50,
                    'endpoint_limits' => [
                        '/api/v1/analytics/*' => 500,
                        '/api/v1/upload/*' => 100
                    ]
                ],
                'ENTERPRISE' => [
                    'per_minute' => 5000,
                    'per_hour' => 250000,
                    'per_day' => 5000000,
                    'burst_per_second' => 100,
                    'endpoint_limits' => [
                        '/api/v1/analytics/*' => 2500,
                        '/api/v1/upload/*' => 500
                    ],
                    'custom_limits' => true
                ],
                'CUSTOM' => [
                    'per_minute' => 10000,
                    'per_hour' => 500000,
                    'per_day' => 10000000,
                    'burst_per_second' => 200,
                    'endpoint_limits' => 'unlimited',
                    'custom_limits' => true
                ]
            ],
            'alert_thresholds' => [
                'warning' => 80,
                'critical' => 95
            ],
            'burst_protection' => [
                'enabled' => true,
                'block_duration' => 300 // 5 minutes
            ]
        ];
    }
    
    private function getTenantId(RequestInterface $request): string
    {
        return $request->getHeader('X-Tenant-ID') ?? 'default';
    }
    
    private function getAPIKey(RequestInterface $request): string
    {
        return $request->getHeader('X-API-Key') ?? '';
    }
    
    private function getEndpoint(RequestInterface $request): string
    {
        return $request->getUri()->getPath();
    }
    
    private function getTenantSubscriptionTier(string $tenantId): string
    {
        // Mock implementation - would query database
        return 'FREE';
    }
    
    private function getRateLimitsForTier(string $tier): array
    {
        return $this->rateLimitConfig['tiers'][$tier] ?? $this->rateLimitConfig['tiers']['FREE'];
    }
    
    private function getUsage(string $tenantId, string $period): int
    {
        // Mock implementation - would query Redis/database
        $key = "usage:$tenantId:$period";
        // In production, get from Redis
        return rand(0, 100);
    }
    
    private function getEndpointSpecificLimit(string $tenantId, string $endpoint, string $method): int
    {
        $tier = $this->getTenantSubscriptionTier($tenantId);
        $limits = $this->getRateLimitsForTier($tier);
        
        foreach ($limits['endpoint_limits'] as $pattern => $limit) {
            if (fnmatch($pattern, $endpoint)) {
                return $limit;
            }
        }
        
        return $limits['per_minute']; // Default to general limit
    }
    
    private function getEndpointUsage(string $tenantId, string $endpoint): int
    {
        // Mock implementation
        return rand(0, 50);
    }
    
    private function getBurstUsage(string $tenantId): int
    {
        // Mock implementation - would check Redis sliding window
        return rand(0, 5);
    }
    
    private function getNextResetTime(string $period): string
    {
        $now = time();
        
        switch ($period) {
            case 'minute':
                return date('Y-m-d H:i:59', $now + 60);
            case 'hour':
                return date('Y-m-d H:59:59', $now + 3600);
            case 'day':
                return date('Y-m-d 23:59:59', $now + 86400);
            default:
                return date('Y-m-d H:i:s', $now + 3600);
        }
    }
    
    private function calculateRetryAfter(array $checkResults): int
    {
        $retryAfter = 0;
        
        foreach ($checkResults as $check) {
            if (!$check['allowed'] && $check['retry_after'] > $retryAfter) {
                $retryAfter = $check['retry_after'];
            }
        }
        
        return $retryAfter;
    }
    
    private function generateRateLimitHeaders(array $checkResults, string $tier): array
    {
        $headers = [];
        
        // Standard rate limit headers
        if (isset($checkResults['minute'])) {
            $headers['X-RateLimit-Limit'] = (string)$checkResults['minute']['limit'];
            $headers['X-RateLimit-Remaining'] = (string)($checkResults['minute']['limit'] - $checkResults['minute']['current']);
            $headers['X-RateLimit-Reset'] = (string)strtotime($checkResults['minute']['reset_time']);
        }
        
        // Custom headers
        $headers['X-RateLimit-Tier'] = $tier;
        $headers['X-RateLimit-Policy'] = 'sliding-window';
        
        // Retry-After header if rate limited
        if (!$checkResults['minute']['allowed']) {
            $headers['Retry-After'] = (string)$checkResults['minute']['retry_after'];
        }
        
        return $headers;
    }
    
    private function incrementUsage(string $tenantId, string $endpoint, string $method): void
    {
        // Implementation would increment counters in Redis
        // For demo, just log the operation
        error_log("Incrementing usage for tenant: $tenantId, endpoint: $endpoint, method: $method");
    }
    
    private function recordRequest(string $tenantId, string $apiKey, string $endpoint, string $method, int $statusCode): void
    {
        // Implementation would record request for analytics
        error_log("Recording request: $tenantId, $endpoint, $method, $statusCode");
    }
    
    private function checkQuotaAlerts(string $tenantId, array $checkResults): void
    {
        // Implementation would check thresholds and send alerts
        foreach ($checkResults as $period => $result) {
            if ($result['current'] > 0) {
                $percentage = ($result['current'] / $result['limit']) * 100;
                
                if ($percentage >= 95) {
                    $this->sendAlert($tenantId, 'critical', "Rate limit almost exceeded for $period period");
                } elseif ($percentage >= 80) {
                    $this->sendAlert($tenantId, 'warning', "Rate limit usage at $percentage% for $period period");
                }
            }
        }
    }
    
    private function sendAlert(string $tenantId, string $level, string $message): void
    {
        // Implementation would send email/webhook alert
        error_log("ALERT [$level] Tenant: $tenantId, Message: $message");
    }
    
    private function getRateLimitForTierAndPeriod(string $tenantId, string $period): int
    {
        $tier = $this->getTenantSubscriptionTier($tenantId);
        $limits = $this->getRateLimitsForTier($tier);
        
        return $limits["per_$period"] ?? 0;
    }
    
    private function getUsagePercentage(string $tenantId, string $period): float
    {
        $current = $this->getUsage($tenantId, $period);
        $limit = $this->getRateLimitForTierAndPeriod($tenantId, $period);
        
        return $limit > 0 ? round(($current / $limit) * 100, 2) : 0;
    }
    
    private function getEndpointUsageBreakdown(string $tenantId, string $period): array
    {
        // Mock implementation
        return [
            '/api/v1/analytics/dashboard' => 450,
            '/api/v1/healthcare/patients' => 320,
            '/api/v1/financial/transactions' => 280
        ];
    }
    
    private function getUsageTimeSeries(string $tenantId, string $period): array
    {
        // Mock implementation - would return hourly/daily data points
        $data = [];
        $hours = $period === 'current' ? 24 : 168; // 24 hours or 1 week
        
        for ($i = $hours; $i >= 0; $i--) {
            $data[] = [
                'timestamp' => date('Y-m-d H:i:s', time() - ($i * 3600)),
                'requests' => rand(100, 500),
                'errors' => rand(0, 10)
            ];
        }
        
        return $data;
    }
    
    private function getUsageProjections(string $tenantId): array
    {
        $currentDayUsage = $this->getUsage($tenantId, 'day');
        $dailyLimit = $this->getRateLimitForTierAndPeriod($tenantId, 'day');
        
        return [
            'projected_daily_total' => $currentDayUsage * 1.2, // Simple projection
            'estimated_limit_breach' => $currentDayUsage > ($dailyLimit * 0.9),
            'days_until_limit' => $dailyLimit > $currentDayUsage ? 
                floor(($dailyLimit - $currentDayUsage) / ($currentDayUsage / 30)) : 0
        ];
    }
    
    private function getActiveAlerts(string $tenantId): array
    {
        // Mock implementation
        return [
            [
                'alert_id' => 'alert_1',
                'type' => 'threshold',
                'level' => 'warning',
                'message' => 'Rate limit usage at 85% for daily period',
                'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour'))
            ]
        ];
    }
    
    private function getTenantRateLimitConfig(string $tenantId): array
    {
        // Mock implementation - would load from database
        return [
            'per_minute' => 100,
            'per_hour' => 5000,
            'per_day' => 100000,
            'burst_limit' => 10,
            'endpoint_overrides' => [],
            'whitelist_endpoints' => [],
            'custom_rules' => [],
            'alert_thresholds' => [
                'warning' => 80,
                'critical' => 95
            ]
        ];
    }
    
    private function validateRateLimitConfig(array $config, string $tenantId): array
    {
        $errors = [];
        
        // Validate limits are positive integers
        foreach (['per_minute', 'per_hour', 'per_day', 'burst_limit'] as $field) {
            if (isset($config[$field]) && (!is_int($config[$field]) || $config[$field] <= 0)) {
                $errors[] = "$field must be a positive integer";
            }
        }
        
        // Validate alert thresholds
        if (isset($config['alert_thresholds'])) {
            $warning = $config['alert_thresholds']['warning'] ?? 80;
            $critical = $config['alert_thresholds']['critical'] ?? 95;
            
            if ($warning >= $critical) {
                $errors[] = 'Warning threshold must be less than critical threshold';
            }
            
            if ($warning > 100 || $critical > 100) {
                $errors[] = 'Thresholds must be between 0 and 100';
            }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }
    
    private function saveRateLimitConfig(string $tenantId, array $config): void
    {
        // Implementation would save to database
        error_log("Saving rate limit config for tenant: $tenantId, " . json_encode($config));
    }
    
    private function logConfigChange(string $tenantId, array $config): void
    {
        error_log("Rate limit config changed for tenant: $tenantId");
    }
    
    private function isAdmin(RequestInterface $request): bool
    {
        // Mock implementation - would check JWT/session
        return true;
    }
    
    private function resetUsagePeriod(string $tenantId, string $period): int
    {
        // Implementation would reset specific period counters
        error_log("Resetting $period usage for tenant: $tenantId");
        return 100; // Mock count
    }
    
    private function resetAllUsage(string $tenantId): int
    {
        // Implementation would reset all usage counters
        error_log("Resetting all usage for tenant: $tenantId");
        return 300; // Mock total count
    }
    
    private function logUsageReset(string $tenantId, string $period): void
    {
        error_log("Usage reset for tenant: $tenantId, period: $period");
    }
    
    private function generateAlertId(): string
    {
        return 'alert_' . uniqid();
    }
    
    private function saveAlertRule(array $alert): void
    {
        error_log("Saving alert rule: " . json_encode($alert));
    }
    
    private function getTenantCurrentLimits(string $tenantId): array
    {
        $tier = $this->getTenantSubscriptionTier($tenantId);
        return $this->getRateLimitsForTier($tier);
    }
    
    private function getUsageSummary(string $tenantId): array
    {
        return [
            'current' => [
                'minute' => $this->getUsage($tenantId, 'minute'),
                'hour' => $this->getUsage($tenantId, 'hour'),
                'day' => $this->getUsage($tenantId, 'day')
            ],
            'limits' => [
                'minute' => $this->getRateLimitForTierAndPeriod($tenantId, 'minute'),
                'hour' => $this->getRateLimitForTierAndPeriod($tenantId, 'hour'),
                'day' => $this->getRateLimitForTierAndPeriod($tenantId, 'day')
            ]
        ];
    }
    
    private function getQuotaStatus(string $tenantId): string
    {
        $dayUsage = $this->getUsage($tenantId, 'day');
        $dayLimit = $this->getRateLimitForTierAndPeriod($tenantId, 'day');
        $percentage = ($dayUsage / $dayLimit) * 100;
        
        if ($percentage >= 95) return 'critical';
        if ($percentage >= 80) return 'warning';
        if ($percentage >= 50) return 'normal';
        return 'low';
    }
    
    private function getUpgradeRecommendations(string $tenantId): array
    {
        $currentTier = $this->getTenantSubscriptionTier($tenantId);
        $recommendations = [];
        
        $dayUsage = $this->getUsage($tenantId, 'day');
        $dayLimit = $this->getRateLimitForTierAndPeriod($tenantId, 'day');
        $usagePercentage = ($dayUsage / $dayLimit) * 100;
        
        if ($usagePercentage > 80) {
            $recommendations[] = [
                'reason' => 'High usage detected',
                'current_usage' => $usagePercentage,
                'recommended_tier' => $this->getNextTier($currentTier),
                'benefits' => $this->getTierBenefits($this->getNextTier($currentTier))
            ];
        }
        
        return $recommendations;
    }
    
    private function getNextTier(string $currentTier): string
    {
        $tierProgression = [
            'FREE' => 'STARTER',
            'STARTER' => 'PROFESSIONAL',
            'PROFESSIONAL' => 'ENTERPRISE',
            'ENTERPRISE' => 'CUSTOM'
        ];
        
        return $tierProgression[$currentTier] ?? $currentTier;
    }
    
    private function getTierBenefits(string $tier): array
    {
        $benefits = [
            'STARTER' => ['Higher rate limits', 'Priority support', 'Advanced analytics'],
            'PROFESSIONAL' => ['Custom rate limits', 'Dedicated support', 'Webhook management'],
            'ENTERPRISE' => ['Unlimited rate limits', 'SLA guarantee', 'Custom integrations'],
            'CUSTOM' => ['Tailored limits', 'White-glove support', 'Custom development']
        ];
        
        return $benefits[$tier] ?? [];
    }
}