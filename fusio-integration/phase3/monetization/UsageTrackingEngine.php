<?php

namespace TrustAI\Phase3\Monetization;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use PSX\Http\RequestInterface as HttpRequestInterface;
use PSX\Http\ResponseInterface as HttpResponseInterface;

/**
 * UsageTrackingEngine
 * 
 * Advanced usage tracking system for TrustAI monetization
 * Tracks detailed API usage metrics for billing and analytics
 * 
 * Features:
 * - Real-time usage monitoring
 * - Multi-dimensional metrics tracking
 * - Historical data aggregation
 * - Cost calculation per endpoint
 * - Usage pattern analysis
 * - Threshold alerting
 * 
 * @author TrustAI Platform
 * @version 3.0.0
 */
class UsageTrackingEngine extends ActionAbstract
{
    private $redis;
    private $mysql;
    private $influxDb;
    
    public function __construct()
    {
        $this->initializeConnections();
    }
    
    /**
     * Handle incoming request and track usage metrics
     */
    public function handle(RequestInterface $request, ContextInterface $context, HttpRequestInterface $http, HttpResponseInterface $response): mixed
    {
        $startTime = microtime(true);
        $requestData = $request->getBody();
        
        // Extract usage tracking information
        $tenantId = $this->getTenantId($request);
        $apiKey = $this->getApiKey($request);
        $endpoint = $context->getOperation()->getName();
        $method = $request->getMethod();
        
        // Initialize usage tracker
        $tracker = new UsageTracker($this->redis, $this->mysql, $this->influxDb);
        
        // Track the request
        $usageRecord = [
            'timestamp' => time(),
            'tenant_id' => $tenantId,
            'api_key' => $apiKey,
            'endpoint' => $endpoint,
            'method' => $method,
            'request_size' => strlen(json_encode($requestData)),
            'user_agent' => $http->getHeader('User-Agent'),
            'ip_address' => $this->getClientIP($http),
            'response_code' => null, // Will be set after response
            'response_time' => null, // Will be calculated
            'region' => $this->getRegion($request),
            'subscription_tier' => $this->getSubscriptionTier($tenantId)
        ];
        
        // Record request initiation
        $tracker->recordRequestStart($usageRecord);
        
        try {
            // Process the request normally
            $result = $this->processRequest($request, $context, $http, $response);
            
            // Calculate response time
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000; // Convert to milliseconds
            
            // Complete usage tracking
            $usageRecord['response_code'] = $response->getStatusCode();
            $usageRecord['response_time'] = $responseTime;
            $usageRecord['success'] = $response->getStatusCode() < 400;
            
            // Calculate costs
            $costCalculator = new CostCalculator($this->mysql);
            $usageRecord['cost'] = $costCalculator->calculateCost($endpoint, $usageRecord['request_size'], $responseTime);
            
            // Finalize tracking
            $tracker->recordRequestComplete($usageRecord);
            
            // Check for threshold violations
            $this->checkThresholds($tenantId, $usageRecord);
            
            return $result;
            
        } catch (\Exception $e) {
            // Track failed request
            $endTime = microtime(true);
            $responseTime = ($endTime - $startTime) * 1000;
            
            $usageRecord['response_code'] = 500;
            $usageRecord['response_time'] = $responseTime;
            $usageRecord['success'] = false;
            $usageRecord['error_message'] = $e->getMessage();
            
            $tracker->recordRequestComplete($usageRecord);
            $this->checkThresholds($tenantId, $usageRecord);
            
            throw $e;
        }
    }
    
    /**
     * Initialize database connections
     */
    private function initializeConnections(): void
    {
        // Redis connection for real-time metrics
        $this->redis = new \Redis();
        $this->redis->connect($_ENV['REDIS_HOST'] ?? 'redis', $_ENV['REDIS_PORT'] ?? 6379);
        
        // MySQL connection for persistent storage
        $this->mysql = new \PDO(
            "mysql:host=" . ($_ENV['DB_HOST'] ?? 'mysql') . ";dbname=" . ($_ENV['DB_NAME'] ?? 'trustai_fusio'),
            $_ENV['DB_USER'] ?? 'trustai_fusio',
            $_ENV['DB_PASSWORD'] ?? 'secure_trustai_fusio_2024'
        );
        
        // InfluxDB connection for time-series data
        $this->influxDb = new \InfluxDB\Client(
            $_ENV['INFLUXDB_HOST'] ?? 'influxdb',
            $_ENV['INFLUXDB_PORT'] ?? 8086,
            $_ENV['INFLUXDB_USER'] ?? 'admin',
            $_ENV['INFLUXDB_PASSWORD'] ?? 'admin123'
        );
    }
    
    /**
     * Get tenant ID from request
     */
    private function getTenantId(RequestInterface $request): string
    {
        // Extract from API key or headers
        $apiKey = $this->getApiKey($request);
        if ($apiKey) {
            return substr($apiKey, 0, 8); // First 8 characters as tenant ID
        }
        
        // Fallback to header
        return $request->getHeader('X-Tenant-ID') ?? 'anonymous';
    }
    
    /**
     * Get API key from request
     */
    private function getApiKey(RequestInterface $request): ?string
    {
        $authHeader = $request->getHeader('Authorization');
        if ($authHeader && strpos($authHeader, 'Bearer ') === 0) {
            return substr($authHeader, 7);
        }
        
        return $request->getHeader('X-API-Key');
    }
    
    /**
     * Get client IP address
     */
    private function getClientIP(HttpRequestInterface $request): string
    {
        return $request->getHeader('X-Forwarded-For') 
            ?: $request->getHeader('X-Real-IP') 
            ?: $request->getServerParams()['REMOTE_ADDR'] 
            ?: 'unknown';
    }
    
    /**
     * Get request region
     */
    private function getRegion(RequestInterface $request): string
    {
        return $request->getHeader('X-Region') ?? 'us-east-1';
    }
    
    /**
     * Get subscription tier
     */
    private function getSubscriptionTier(string $tenantId): string
    {
        $stmt = $this->mysql->prepare("SELECT subscription_tier FROM tenants WHERE id = ?");
        $stmt->execute([$tenantId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return $result['subscription_tier'] ?? 'free';
    }
    
    /**
     * Check usage thresholds
     */
    private function checkThresholds(string $tenantId, array $usageRecord): void
    {
        $thresholdChecker = new ThresholdChecker($this->mysql, $this->redis);
        $thresholdChecker->checkAndAlert($tenantId, $usageRecord);
    }
    
    /**
     * Process the original request (placeholder for actual business logic)
     */
    private function processRequest(RequestInterface $request, ContextInterface $context, HttpRequestInterface $http, HttpResponseInterface $response): mixed
    {
        // This would contain the actual business logic
        // For now, return a mock response
        return [
            'status' => 'success',
            'message' => 'Request processed successfully',
            'timestamp' => time(),
            'usage_tracked' => true
        ];
    }
}

/**
 * UsageTracker - Core usage tracking functionality
 */
class UsageTracker
{
    private $redis;
    private $mysql;
    private $influxDb;
    
    public function __construct($redis, $mysql, $influxDb)
    {
        $this->redis = $redis;
        $this->mysql = $mysql;
        $this->influxDb = $influxDb;
    }
    
    /**
     * Record request start
     */
    public function recordRequestStart(array $usageRecord): void
    {
        $key = "usage:requests:{$usageRecord['tenant_id']}:" . date('Y-m-d-H');
        $this->redis->incr($key);
        $this->redis->expire($key, 86400); // Expire after 24 hours
        
        // Store detailed record in Redis for real-time analysis
        $recordKey = "usage:detail:" . uniqid();
        $this->redis->setex($recordKey, 3600, json_encode($usageRecord));
    }
    
    /**
     * Record request completion
     */
    public function recordRequestComplete(array $usageRecord): void
    {
        // Update aggregate metrics
        $this->updateAggregates($usageRecord);
        
        // Store in InfluxDB for time-series analysis
        $this->storeInInfluxDB($usageRecord);
        
        // Update billing records
        $this->updateBillingRecords($usageRecord);
        
        // Trigger real-time analytics
        $this->triggerRealtimeAnalytics($usageRecord);
    }
    
    /**
     * Update aggregate metrics
     */
    private function updateAggregates(array $usageRecord): void
    {
        $tenantId = $usageRecord['tenant_id'];
        $date = date('Y-m-d');
        
        // Daily aggregates
        $dailyKey = "usage:daily:{$tenantId}:{$date}";
        $this->redis->hIncrBy($dailyKey, 'total_requests', 1);
        $this->redis->hIncrByFloat($dailyKey, 'total_cost', $usageRecord['cost']);
        $this->redis->hIncrBy($dailyKey, 'total_response_time', $usageRecord['response_time']);
        
        // Endpoint-specific aggregates
        $endpointKey = "usage:endpoint:{$tenantId}:{$usageRecord['endpoint']}:{$date}";
        $this->redis->hIncrBy($endpointKey, 'requests', 1);
        $this->redis->hIncrByFloat($endpointKey, 'cost', $usageRecord['cost']);
        
        // Set expiration
        $this->redis->expire($dailyKey, 2592000); // 30 days
        $this->redis->expire($endpointKey, 2592000); // 30 days
    }
    
    /**
     * Store usage data in InfluxDB
     */
    private function storeInInfluxDB(array $usageRecord): void
    {
        $database = $this->influxDb->selectDatabase('trustai_usage');
        
        $point = new \InfluxDB\Point(
            'api_requests',
            $usageRecord['cost'],
            [
                'tenant_id' => $usageRecord['tenant_id'],
                'endpoint' => $usageRecord['endpoint'],
                'method' => $usageRecord['method'],
                'subscription_tier' => $usageRecord['subscription_tier'],
                'region' => $usageRecord['region'],
                'success' => $usageRecord['success'] ? 'true' : 'false'
            ],
            [
                'response_time' => $usageRecord['response_time'],
                'request_size' => $usageRecord['request_size']
            ],
            $usageRecord['timestamp']
        );
        
        $database->writePoint($point);
    }
    
    /**
     * Update billing records
     */
    private function updateBillingRecords(array $usageRecord): void
    {
        $stmt = $this->mysql->prepare("
            INSERT INTO usage_billing 
            (tenant_id, endpoint, method, cost, response_time, request_size, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $usageRecord['tenant_id'],
            $usageRecord['endpoint'],
            $usageRecord['method'],
            $usageRecord['cost'],
            $usageRecord['response_time'],
            $usageRecord['request_size']
        ]);
    }
    
    /**
     * Trigger real-time analytics
     */
    private function triggerRealtimeAnalytics(array $usageRecord): void
    {
        // Push to real-time analytics pipeline
        $analyticsKey = "analytics:realtime:" . $usageRecord['tenant_id'];
        $this->redis->lpush($analyticsKey, json_encode($usageRecord));
        $this->redis->ltrim($analyticsKey, 0, 999); // Keep last 1000 records
        
        // Trigger threshold checks
        $this->checkUsageThresholds($usageRecord['tenant_id']);
    }
    
    /**
     * Check usage thresholds for tenant
     */
    private function checkUsageThresholds(string $tenantId): void
    {
        // Get current usage for the day
        $dailyUsage = $this->getDailyUsage($tenantId);
        $limits = $this->getTenantLimits($tenantId);
        
        if ($dailyUsage['total_requests'] > $limits['daily_requests'] * 0.8) {
            $this->sendThresholdAlert($tenantId, 'daily_requests', $dailyUsage['total_requests'], $limits['daily_requests']);
        }
        
        if ($dailyUsage['total_cost'] > $limits['daily_cost'] * 0.8) {
            $this->sendThresholdAlert($tenantId, 'daily_cost', $dailyUsage['total_cost'], $limits['daily_cost']);
        }
    }
    
    /**
     * Get daily usage for tenant
     */
    private function getDailyUsage(string $tenantId): array
    {
        $dailyKey = "usage:daily:{$tenantId}:" . date('Y-m-d');
        $usage = $this->redis->hGetAll($dailyKey);
        
        return [
            'total_requests' => (int)($usage['total_requests'] ?? 0),
            'total_cost' => (float)($usage['total_cost'] ?? 0.0),
            'avg_response_time' => (float)($usage['total_response_time'] ?? 0.0) / max(1, (int)($usage['total_requests'] ?? 1))
        ];
    }
    
    /**
     * Get tenant limits
     */
    private function getTenantLimits(string $tenantId): array
    {
        $stmt = $this->mysql->prepare("
            SELECT daily_request_limit, daily_cost_limit 
            FROM subscription_tiers st
            JOIN tenants t ON t.subscription_tier = st.tier_name
            WHERE t.id = ?
        ");
        $stmt->execute([$tenantId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return [
            'daily_requests' => $result['daily_request_limit'] ?? 1000,
            'daily_cost' => $result['daily_cost_limit'] ?? 10.0
        ];
    }
    
    /**
     * Send threshold alert
     */
    private function sendThresholdAlert(string $tenantId, string $metric, $current, $limit): void
    {
        $alert = [
            'tenant_id' => $tenantId,
            'metric' => $metric,
            'current_value' => $current,
            'limit' => $limit,
            'percentage' => ($current / $limit) * 100,
            'timestamp' => time(),
            'severity' => ($current / $limit) > 0.9 ? 'critical' : 'warning'
        ];
        
        // Store alert in database
        $stmt = $this->mysql->prepare("
            INSERT INTO usage_alerts 
            (tenant_id, metric, current_value, limit_value, percentage, severity, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $tenantId, $metric, $current, $limit, $alert['percentage'], $alert['severity']
        ]);
        
        // Send notification (email, webhook, etc.)
        $this->sendNotification($alert);
    }
    
    /**
     * Send notification
     */
    private function sendNotification(array $alert): void
    {
        // Implementation for sending notifications
        // This could be email, Slack, webhook, etc.
        error_log("Usage threshold alert: " . json_encode($alert));
    }
}

/**
 * CostCalculator - Calculate costs per API usage
 */
class CostCalculator
{
    private $mysql;
    
    public function __construct($mysql)
    {
        $this->mysql = $mysql;
    }
    
    /**
     * Calculate cost for an API request
     */
    public function calculateCost(string $endpoint, int $requestSize, float $responseTime): float
    {
        // Get endpoint pricing
        $pricing = $this->getEndpointPricing($endpoint);
        
        $baseCost = $pricing['base_cost'];
        $sizeCost = ($requestSize / 1024) * $pricing['cost_per_kb'];
        $timeCost = ($responseTime / 1000) * $pricing['cost_per_second'];
        
        return round($baseCost + $sizeCost + $timeCost, 6);
    }
    
    /**
     * Get endpoint pricing configuration
     */
    private function getEndpointPricing(string $endpoint): array
    {
        $stmt = $this->mysql->prepare("
            SELECT base_cost, cost_per_kb, cost_per_second 
            FROM endpoint_pricing 
            WHERE endpoint = ? OR endpoint = '*'
            ORDER BY LENGTH(endpoint) DESC 
            LIMIT 1
        ");
        $stmt->execute([$endpoint]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return $result ?: [
            'base_cost' => 0.001,
            'cost_per_kb' => 0.0001,
            'cost_per_second' => 0.01
        ];
    }
}

/**
 * ThresholdChecker - Monitor and check usage thresholds
 */
class ThresholdChecker
{
    private $mysql;
    private $redis;
    
    public function __construct($mysql, $redis)
    {
        $this->mysql = $mysql;
        $this->redis = $redis;
    }
    
    /**
     * Check and alert on threshold violations
     */
    public function checkAndAlert(string $tenantId, array $usageRecord): void
    {
        $limits = $this->getTenantLimits($tenantId);
        $currentUsage = $this->getCurrentUsage($tenantId);
        
        foreach ($limits as $metric => $limit) {
            if (isset($currentUsage[$metric]) && $currentUsage[$metric] > $limit * 0.8) {
                $this->createThresholdAlert($tenantId, $metric, $currentUsage[$metric], $limit);
            }
        }
    }
    
    /**
     * Get tenant limits
     */
    private function getTenantLimits(string $tenantId): array
    {
        $stmt = $this->mysql->prepare("
            SELECT st.* 
            FROM subscription_tiers st
            JOIN tenants t ON t.subscription_tier = st.tier_name
            WHERE t.id = ?
        ");
        $stmt->execute([$tenantId]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    }
    
    /**
     * Get current usage
     */
    private function getCurrentUsage(string $tenantId): array
    {
        $dailyKey = "usage:daily:{$tenantId}:" . date('Y-m-d');
        return $this->redis->hGetAll($dailyKey);
    }
    
    /**
     * Create threshold alert
     */
    private function createThresholdAlert(string $tenantId, string $metric, $current, $limit): void
    {
        $percentage = ($current / $limit) * 100;
        
        $stmt = $this->mysql->prepare("
            INSERT INTO usage_alerts 
            (tenant_id, metric, current_value, limit_value, percentage, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([$tenantId, $metric, $current, $limit, $percentage]);
    }
}