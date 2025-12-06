<?php

namespace TrustAI\Phase3\Monetization;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use PSX\Http\RequestInterface as HttpRequestInterface;
use PSX\Http\ResponseInterface as HttpResponseInterface;

/**
 * TierManagementEngine
 * 
 * Automated subscription tier management and enforcement system
 * Handles tier upgrades, downgrades, feature gating, and compliance
 * 
 * Features:
 * - Automatic tier enforcement
 * - Feature gating based on subscription
 * - Tier upgrade/downgrade automation
 * - Compliance monitoring
 * - Usage limit enforcement
 * - Billing integration
 * 
 * @author TrustAI Platform
 * @version 3.0.0
 */
class TierManagementEngine extends ActionAbstract
{
    private $mysql;
    private $redis;
    private $notificationService;
    
    public function __construct()
    {
        $this->initializeConnections();
    }
    
    /**
     * Handle tier management requests
     */
    public function handle(RequestInterface $request, ContextInterface $context, HttpRequestInterface $http, HttpResponseInterface $response): mixed
    {
        $action = $request->getParameter('action') ?? 'check_access';
        $tenantId = $this->getTenantId($request);
        
        switch ($action) {
            case 'check_access':
                return $this->checkFeatureAccess($request, $tenantId);
            
            case 'enforce_limits':
                return $this->enforceUsageLimits($request, $tenantId);
            
            case 'upgrade_tier':
                return $this->upgradeSubscriptionTier($request, $tenantId);
            
            case 'downgrade_tier':
                return $this->downgradeSubscriptionTier($request, $tenantId);
            
            case 'get_available_tiers':
                return $this->getAvailableTiers($request, $tenantId);
            
            case 'calculate_upgrade_cost':
                return $this->calculateUpgradeCost($request, $tenantId);
            
            case 'validate_tier_change':
                return $this->validateTierChange($request, $tenantId);
            
            case 'apply_tier_changes':
                return $this->applyTierChanges($request, $tenantId);
            
            case 'tier_compliance_check':
                return $this->checkTierCompliance($request, $tenantId);
            
            default:
                return $this->checkFeatureAccess($request, $tenantId);
        }
    }
    
    /**
     * Initialize database connections
     */
    private function initializeConnections(): void
    {
        // MySQL connection
        $this->mysql = new \PDO(
            "mysql:host=" . ($_ENV['DB_HOST'] ?? 'mysql') . ";dbname=" . ($_ENV['DB_NAME'] ?? 'trustai_fusio'),
            $_ENV['DB_USER'] ?? 'trustai_fusio',
            $_ENV['DB_PASSWORD'] ?? 'secure_trustai_fusio_2024'
        );
        
        // Redis connection
        $this->redis = new \Redis();
        $this->redis->connect($_ENV['REDIS_HOST'] ?? 'redis', $_ENV['REDIS_PORT'] ?? 6379);
        
        // Initialize notification service
        $this->notificationService = new NotificationService();
    }
    
    /**
     * Get tenant ID from request
     */
    private function getTenantId(RequestInterface $request): string
    {
        $apiKey = $request->getHeader('X-API-Key');
        if ($apiKey) {
            return substr($apiKey, 0, 8);
        }
        return $request->getHeader('X-Tenant-ID') ?? 'anonymous';
    }
    
    /**
     * Check feature access based on subscription tier
     */
    public function checkFeatureAccess(RequestInterface $request, string $tenantId): array
    {
        $feature = $request->getParameter('feature');
        $endpoint = $context->getOperation()->getName() ?? $request->getParameter('endpoint');
        
        if (!$feature && !$endpoint) {
            throw new \InvalidArgumentException('Feature or endpoint must be specified');
        }
        
        $tenant = $this->getTenantDetails($tenantId);
        $currentTier = $this->getCurrentTier($tenantId);
        $featurePermissions = $this->getFeaturePermissions($currentTier);
        
        // Check if feature is allowed
        $hasAccess = $this->validateFeatureAccess($feature, $endpoint, $featurePermissions);
        
        // Log access attempt
        $this->logAccessAttempt($tenantId, $feature, $endpoint, $hasAccess);
        
        if (!$hasAccess) {
            $this->sendAccessDeniedNotification($tenantId, $feature, $currentTier);
        }
        
        return [
            'has_access' => $hasAccess,
            'tenant_id' => $tenantId,
            'current_tier' => $currentTier,
            'feature' => $feature,
            'endpoint' => $endpoint,
            'required_tier' => $this->getRequiredTier($feature, $endpoint),
            'upgrade_available' => $this->hasUpgradeAvailable($tenantId),
            'recommended_tier' => $this->getRecommendedTier($tenantId, $feature)
        ];
    }
    
    /**
     * Enforce usage limits for subscription tier
     */
    public function enforceUsageLimits(RequestInterface $request, string $tenantId): array
    {
        $usageType = $request->getParameter('usage_type'); // requests, cost, storage, etc.
        $currentUsage = $request->getParameter('current_usage');
        
        if (!$usageType) {
            throw new \InvalidArgumentException('Usage type must be specified');
        }
        
        $tierLimits = $this->getTierLimits($tenantId);
        $currentTier = $this->getCurrentTier($tenantId);
        
        $limit = $tierLimits[$usageType] ?? null;
        $usagePercentage = $limit ? ($currentUsage / $limit) * 100 : 0;
        
        // Check if limit is exceeded
        $isWithinLimit = $limit === null || $currentUsage <= $limit;
        
        // Update real-time usage tracking
        $this->updateRealTimeUsage($tenantId, $usageType, $currentUsage);
        
        // Check for threshold alerts
        $this->checkUsageThresholds($tenantId, $usageType, $currentUsage, $limit);
        
        // Handle limit exceeded
        if (!$isWithinLimit) {
            $this->handleLimitExceeded($tenantId, $usageType, $currentUsage, $limit);
        }
        
        return [
            'within_limit' => $isWithinLimit,
            'tenant_id' => $tenantId,
            'usage_type' => $usageType,
            'current_usage' => $currentUsage,
            'limit' => $limit,
            'usage_percentage' => round($usagePercentage, 2),
            'current_tier' => $currentTier,
            'can_upgrade' => $this->canUpgrade($tenantId),
            'recommended_action' => $this->getRecommendedAction($usagePercentage)
        ];
    }
    
    /**
     * Upgrade subscription tier
     */
    public function upgradeSubscriptionTier(RequestInterface $request, string $tenantId): array
    {
        $newTier = $request->getParameter('new_tier');
        $upgradeReason = $request->getParameter('reason') ?? 'manual';
        
        if (!$newTier) {
            throw new \InvalidArgumentException('New tier must be specified');
        }
        
        $currentTier = $this->getCurrentTier($tenantId);
        
        // Validate upgrade path
        $validation = $this->validateTierUpgrade($currentTier, $newTier);
        if (!$validation['valid']) {
            throw new \InvalidArgumentException('Invalid upgrade: ' . $validation['reason']);
        }
        
        // Calculate prorated cost
        $upgradeCost = $this->calculateProratedUpgradeCost($tenantId, $currentTier, $newTier);
        
        // Process payment if required
        if ($upgradeCost > 0) {
            $paymentResult = $this->processUpgradePayment($tenantId, $upgradeCost);
            if (!$paymentResult['success']) {
                throw new \Exception('Payment failed: ' . $paymentResult['error']);
            }
        }
        
        // Apply tier upgrade
        $this->applyTierUpgrade($tenantId, $currentTier, $newTier, $upgradeReason);
        
        // Update feature permissions
        $this->updateFeatureAccess($tenantId, $newTier);
        
        // Send notification
        $this->sendTierUpgradeNotification($tenantId, $currentTier, $newTier, $upgradeCost);
        
        // Log tier change
        $this->logTierChange($tenantId, $currentTier, $newTier, 'upgrade', $upgradeReason);
        
        return [
            'success' => true,
            'tenant_id' => $tenantId,
            'previous_tier' => $currentTier,
            'new_tier' => $newTier,
            'upgrade_cost' => $upgradeCost,
            'effective_date' => date('Y-m-d H:i:s'),
            'next_billing_date' => $this->getNextBillingDate($tenantId),
            'features_enabled' => $this->getTierFeatures($newTier)
        ];
    }
    
    /**
     * Downgrade subscription tier
     */
    public function downgradeSubscriptionTier(RequestInterface $request, string $tenantId): array
    {
        $newTier = $request->getParameter('new_tier');
        $downgradeReason = $request->getParameter('reason') ?? 'manual';
        
        if (!$newTier) {
            throw new \InvalidArgumentException('New tier must be specified');
        }
        
        $currentTier = $this->getCurrentTier($tenantId);
        
        // Validate downgrade
        $validation = $this->validateTierDowngrade($currentTier, $newTier);
        if (!$validation['valid']) {
            throw new \InvalidArgumentException('Invalid downgrade: ' . $validation['reason']);
        }
        
        // Check for feature conflicts
        $featureConflicts = $this->checkFeatureConflicts($tenantId, $currentTier, $newTier);
        if (!empty($featureConflicts)) {
            $this->handleFeatureConflicts($tenantId, $featureConflicts);
        }
        
        // Apply tier downgrade
        $this->applyTierDowngrade($tenantId, $currentTier, $newTier, $downgradeReason);
        
        // Update feature permissions
        $this->updateFeatureAccess($tenantId, $newTier);
        
        // Calculate prorated refund
        $refundAmount = $this->calculateProratedRefund($tenantId, $currentTier, $newTier);
        
        // Process refund if applicable
        if ($refundAmount > 0) {
            $this->processRefund($tenantId, $refundAmount);
        }
        
        // Send notification
        $this->sendTierDowngradeNotification($tenantId, $currentTier, $newTier, $refundAmount);
        
        // Log tier change
        $this->logTierChange($tenantId, $currentTier, $newTier, 'downgrade', $downgradeReason);
        
        return [
            'success' => true,
            'tenant_id' => $tenantId,
            'previous_tier' => $currentTier,
            'new_tier' => $newTier,
            'refund_amount' => $refundAmount,
            'effective_date' => date('Y-m-d H:i:s'),
            'features_affected' => $featureConflicts,
            'features_retained' => $this->getCommonFeatures($currentTier, $newTier)
        ];
    }
    
    /**
     * Get available tiers for tenant
     */
    public function getAvailableTiers(RequestInterface $request, string $tenantId): array
    {
        $currentTier = $this->getCurrentTier($tenantId);
        $usagePatterns = $this->analyzeUsagePatterns($tenantId);
        $allTiers = $this->getAllTiers();
        
        $availableTiers = [];
        foreach ($allTiers as $tier) {
            $tierInfo = [
                'tier_name' => $tier['tier_name'],
                'tier_display_name' => $tier['tier_display_name'],
                'monthly_price' => $tier['monthly_price'],
                'features' => json_decode($tier['features'], true),
                'limits' => [
                    'monthly_requests' => $tier['monthly_request_limit'],
                    'monthly_cost' => $tier['monthly_cost_limit'],
                    'storage_gb' => $tier['storage_limit_gb'],
                    'concurrent_requests' => $tier['concurrent_request_limit']
                ],
                'is_current' => $tier['tier_name'] === $currentTier,
                'is_available' => $this->isTierAvailable($tier, $usagePatterns),
                'recommendation_score' => $this->calculateTierRecommendation($tier, $usagePatterns)
            ];
            
            $availableTiers[] = $tierInfo;
        }
        
        // Sort by recommendation score
        usort($availableTiers, function($a, $b) {
            return $b['recommendation_score'] <=> $a['recommendation_score'];
        });
        
        return [
            'current_tier' => $currentTier,
            'available_tiers' => $availableTiers,
            'usage_analysis' => $usagePatterns,
            'recommended_tier' => $availableTiers[0]['tier_name'] ?? $currentTier
        ];
    }
    
    /**
     * Calculate upgrade cost
     */
    public function calculateUpgradeCost(RequestInterface $request, string $tenantId): array
    {
        $newTier = $request->getParameter('new_tier');
        $currentTier = $this->getCurrentTier($tenantId);
        
        if (!$newTier) {
            throw new \InvalidArgumentException('New tier must be specified');
        }
        
        $currentTierDetails = $this->getTierDetails($currentTier);
        $newTierDetails = $this->getTierDetails($newTier);
        
        $currentPrice = $currentTierDetails['monthly_price'];
        $newPrice = $newTierDetails['monthly_price'];
        
        // Calculate prorated cost for remaining billing period
        $daysRemaining = $this->getDaysRemainingInBillingPeriod($tenantId);
        $totalDaysInPeriod = $this->getTotalDaysInBillingPeriod($tenantId);
        
        $proratedNewCost = ($newPrice * $daysRemaining) / $totalDaysInPeriod;
        $proratedCurrentCost = ($currentPrice * $daysRemaining) / $totalDaysInPeriod;
        
        $upgradeCost = max(0, $proratedNewCost - $proratedCurrentCost);
        
        // Calculate monthly savings/loss for future periods
        $monthlyDifference = $newPrice - $currentPrice;
        
        return [
            'current_tier' => $currentTier,
            'new_tier' => $newTier,
            'upgrade_cost' => round($upgradeCost, 2),
            'monthly_price_difference' => round($monthlyDifference, 2),
            'proration_details' => [
                'days_remaining' => $daysRemaining,
                'total_days_period' => $totalDaysInPeriod,
                'prorated_current_cost' => round($proratedCurrentCost, 2),
                'prorated_new_cost' => round($proratedNewCost, 2)
            ],
            'effective_immediately' => $daysRemaining === $totalDaysInPeriod
        ];
    }
    
    /**
     * Check tier compliance
     */
    public function checkTierCompliance(RequestInterface $request, string $tenantId): array
    {
        $currentTier = $this->getCurrentTier($tenantId);
        $currentUsage = $this->getCurrentUsage($tenantId);
        $tierLimits = $this->getTierLimits($tenantId);
        
        $complianceIssues = [];
        $upcomingViolations = [];
        
        foreach ($tierLimits as $usageType => $limit) {
            if ($limit && $currentUsage[$usageType] > $limit) {
                $complianceIssues[] = [
                    'type' => 'limit_exceeded',
                    'usage_type' => $usageType,
                    'current_usage' => $currentUsage[$usageType],
                    'limit' => $limit,
                    'severity' => 'high'
                ];
            } elseif ($limit && $currentUsage[$usageType] > ($limit * 0.8)) {
                $upcomingViolations[] = [
                    'type' => 'approaching_limit',
                    'usage_type' => $usageType,
                    'current_usage' => $currentUsage[$usageType],
                    'limit' => $limit,
                    'percentage' => round(($currentUsage[$usageType] / $limit) * 100, 2)
                ];
            }
        }
        
        // Check feature compliance
        $featureCompliance = $this->checkFeatureCompliance($tenantId, $currentTier);
        
        return [
            'tenant_id' => $tenantId,
            'current_tier' => $currentTier,
            'is_compliant' => empty($complianceIssues),
            'compliance_issues' => $complianceIssues,
            'upcoming_violations' => $upcomingViolations,
            'feature_compliance' => $featureCompliance,
            'recommended_actions' => $this->getComplianceRecommendations($complianceIssues, $upcomingViolations)
        ];
    }
    
    /**
     * Get tenant details
     */
    private function getTenantDetails(string $tenantId): array
    {
        $stmt = $this->mysql->prepare("
            SELECT * FROM tenants WHERE id = ?
        ");
        $stmt->execute([$tenantId]);
        $tenant = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if (!$tenant) {
            throw new \Exception('Tenant not found');
        }
        
        return $tenant;
    }
    
    /**
     * Get current subscription tier
     */
    private function getCurrentTier(string $tenantId): string
    {
        $tenant = $this->getTenantDetails($tenantId);
        return $tenant['subscription_tier'] ?? 'free';
    }
    
    /**
     * Get feature permissions for tier
     */
    private function getFeaturePermissions(string $tier): array
    {
        $stmt = $this->mysql->prepare("
            SELECT features FROM subscription_tiers WHERE tier_name = ?
        ");
        $stmt->execute([$tier]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return $result ? json_decode($result['features'], true) : [];
    }
    
    /**
     * Validate feature access
     */
    private function validateFeatureAccess(?string $feature, ?string $endpoint, array $permissions): bool
    {
        if ($feature && isset($permissions[$feature])) {
            return (bool)$permissions[$feature];
        }
        
        if ($endpoint) {
            // Check endpoint-based permissions
            return $this->checkEndpointPermissions($endpoint, $permissions);
        }
        
        return false;
    }
    
    /**
     * Check endpoint permissions
     */
    private function checkEndpointPermissions(string $endpoint, array $permissions): bool
    {
        // Endpoint-based permission checking logic
        $endpointPrefix = explode('/', $endpoint)[0] ?? '';
        
        return isset($permissions[$endpointPrefix]) ? (bool)$permissions[$endpointPrefix] : true;
    }
    
    /**
     * Get required tier for feature
     */
    private function getRequiredTier(?string $feature, ?string $endpoint): ?string
    {
        if ($feature) {
            $stmt = $this->mysql->prepare("
                SELECT tier_name FROM tier_feature_requirements 
                WHERE feature_name = ?
                ORDER BY required_tier_level ASC 
                LIMIT 1
            ");
            $stmt->execute([$feature]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $result['tier_name'] ?? null;
        }
        
        if ($endpoint) {
            // Check endpoint requirements
            $stmt = $this->mysql->prepare("
                SELECT tier_name FROM endpoint_tier_requirements 
                WHERE endpoint_pattern = ?
                ORDER BY required_tier_level ASC 
                LIMIT 1
            ");
            $stmt->execute([$endpoint]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $result['tier_name'] ?? null;
        }
        
        return null;
    }
    
    /**
     * Get tier limits
     */
    private function getTierLimits(string $tenantId): array
    {
        $tier = $this->getCurrentTier($tenantId);
        
        $stmt = $this->mysql->prepare("
            SELECT * FROM subscription_tiers WHERE tier_name = ?
        ");
        $stmt->execute([$tier]);
        $tierDetails = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return [
            'monthly_requests' => $tierDetails['monthly_request_limit'] ?? null,
            'monthly_cost' => $tierDetails['monthly_cost_limit'] ?? null,
            'storage_gb' => $tierDetails['storage_limit_gb'] ?? null,
            'concurrent_requests' => $tierDetails['concurrent_request_limit'] ?? null
        ];
    }
    
    /**
     * Update real-time usage tracking
     */
    private function updateRealTimeUsage(string $tenantId, string $usageType, float $currentUsage): void
    {
        $key = "usage:realtime:{$tenantId}:{$usageType}";
        $this->redis->setex($key, 3600, $currentUsage);
        
        // Update usage trend
        $trendKey = "usage:trend:{$tenantId}:{$usageType}";
        $this->redis->lpush($trendKey, $currentUsage);
        $this->redis->ltrim($trendKey, 0, 99); // Keep last 100 data points
    }
    
    /**
     * Check usage thresholds
     */
    private function checkUsageThresholds(string $tenantId, string $usageType, float $currentUsage, ?float $limit): void
    {
        if (!$limit) return;
        
        $percentage = ($currentUsage / $limit) * 100;
        
        if ($percentage >= 90) {
            $this->sendCriticalThresholdAlert($tenantId, $usageType, $currentUsage, $limit);
        } elseif ($percentage >= 80) {
            $this->sendWarningThresholdAlert($tenantId, $usageType, $currentUsage, $limit);
        }
    }
    
    /**
     * Handle limit exceeded
     */
    private function handleLimitExceeded(string $tenantId, string $usageType, float $currentUsage, float $limit): void
    {
        // Log the violation
        $this->logLimitViolation($tenantId, $usageType, $currentUsage, $limit);
        
        // Take action based on usage type
        switch ($usageType) {
            case 'monthly_requests':
                $this->throttleAPIRequests($tenantId);
                break;
            case 'storage_gb':
                $this->restrictStorageAccess($tenantId);
                break;
            case 'concurrent_requests':
                $this->limitConcurrentConnections($tenantId);
                break;
        }
        
        // Send notification
        $this->sendLimitExceededNotification($tenantId, $usageType, $currentUsage, $limit);
    }
    
    /**
     * Get all available tiers
     */
    private function getAllTiers(): array
    {
        $stmt = $this->mysql->prepare("
            SELECT * FROM subscription_tiers 
            WHERE status = 'active' 
            ORDER BY tier_level ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Log access attempt
     */
    private function logAccessAttempt(string $tenantId, ?string $feature, ?string $endpoint, bool $granted): void
    {
        $stmt = $this->mysql->prepare("
            INSERT INTO access_log 
            (tenant_id, feature, endpoint, access_granted, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([$tenantId, $feature, $endpoint, $granted ? 1 : 0]);
    }
    
    /**
     * Send access denied notification
     */
    private function sendAccessDeniedNotification(string $tenantId, ?string $feature, string $currentTier): void
    {
        $notification = [
            'type' => 'access_denied',
            'tenant_id' => $tenantId,
            'feature' => $feature,
            'current_tier' => $currentTier,
            'message' => "Access denied to feature: {$feature}. Upgrade required."
        ];
        
        $this->notificationService->sendNotification($tenantId, $notification);
    }
    
    /**
     * Analyze usage patterns
     */
    private function analyzeUsagePatterns(string $tenantId): array
    {
        // Get last 30 days of usage data
        $stmt = $this->mysql->prepare("
            SELECT 
                DATE(created_at) as usage_date,
                COUNT(*) as daily_requests,
                SUM(cost) as daily_cost,
                AVG(response_time) as avg_response_time
            FROM usage_billing 
            WHERE tenant_id = ? 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY usage_date DESC
        ");
        $stmt->execute([$tenantId]);
        $dailyUsage = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        // Calculate trends
        $totalRequests = array_sum(array_column($dailyUsage, 'daily_requests'));
        $totalCost = array_sum(array_column($dailyUsage, 'daily_cost'));
        $avgDailyRequests = count($dailyUsage) > 0 ? $totalRequests / count($dailyUsage) : 0;
        $avgDailyCost = count($dailyUsage) > 0 ? $totalCost / count($dailyUsage) : 0;
        
        // Detect growth trends
        $recentWeekAvg = $this->calculateRecentAverage($dailyUsage, 7);
        $previousWeekAvg = $this->calculateRecentAverage($dailyUsage, 7, 7);
        
        $requestGrowthRate = $previousWeekAvg['requests'] > 0 
            ? (($recentWeekAvg['requests'] - $previousWeekAvg['requests']) / $previousWeekAvg['requests']) * 100 
            : 0;
        
        return [
            'total_requests_30d' => $totalRequests,
            'total_cost_30d' => $totalCost,
            'avg_daily_requests' => round($avgDailyRequests, 2),
            'avg_daily_cost' => round($avgDailyCost, 2),
            'request_growth_rate' => round($requestGrowthRate, 2),
            'peak_usage_day' => $this->findPeakUsageDay($dailyUsage),
            'usage_trend' => $this->determineUsageTrend($dailyUsage)
        ];
    }
    
    /**
     * Calculate tier recommendation score
     */
    private function calculateTierRecommendation(array $tier, array $usagePatterns): float
    {
        $score = 0;
        
        // Factor 1: Current usage vs tier limits (40% weight)
        $usageUtilization = $this->calculateUsageUtilization($usagePatterns, $tier);
        $score += $usageUtilization * 0.4;
        
        // Factor 2: Growth trend (30% weight)
        $growthFactor = $this->calculateGrowthFactor($usagePatterns['request_growth_rate']);
        $score += $growthFactor * 0.3;
        
        // Factor 3: Cost efficiency (20% weight)
        $costEfficiency = $this->calculateCostEfficiency($tier['monthly_price'], $usagePatterns['total_cost_30d']);
        $score += $costEfficiency * 0.2;
        
        // Factor 4: Feature completeness (10% weight)
        $featureScore = $this->calculateFeatureScore($tier['features']);
        $score += $featureScore * 0.1;
        
        return $score;
    }
    
    /**
     * Send tier upgrade notification
     */
    private function sendTierUpgradeNotification(string $tenantId, string $fromTier, string $toTier, float $cost): void
    {
        $notification = [
            'type' => 'tier_upgrade',
            'tenant_id' => $tenantId,
            'from_tier' => $fromTier,
            'to_tier' => $toTier,
            'cost' => $cost,
            'message' => "Successfully upgraded from {$fromTier} to {$toTier}"
        ];
        
        $this->notificationService->sendNotification($tenantId, $notification);
    }
    
    /**
     * Log tier change
     */
    private function logTierChange(string $tenantId, string $fromTier, string $toTier, string $changeType, string $reason): void
    {
        $stmt = $this->mysql->prepare("
            INSERT INTO tier_change_log 
            (tenant_id, from_tier, to_tier, change_type, reason, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([$tenantId, $fromTier, $toTier, $changeType, $reason]);
    }
}

/**
 * NotificationService - Handle all notifications
 */
class NotificationService
{
    private $mysql;
    private $redis;
    
    public function __construct()
    {
        $this->mysql = new \PDO(
            "mysql:host=" . ($_ENV['DB_HOST'] ?? 'mysql') . ";dbname=" . ($_ENV['DB_NAME'] ?? 'trustai_fusio'),
            $_ENV['DB_USER'] ?? 'trustai_fusio',
            $_ENV['DB_PASSWORD'] ?? 'secure_trustai_fusio_2024'
        );
        
        $this->redis = new \Redis();
        $this->redis->connect($_ENV['REDIS_HOST'] ?? 'redis', $_ENV['REDIS_PORT'] ?? 6379);
    }
    
    /**
     * Send notification to tenant
     */
    public function sendNotification(string $tenantId, array $notification): void
    {
        // Store in database
        $stmt = $this->mysql->prepare("
            INSERT INTO notifications 
            (tenant_id, type, data, status, created_at) 
            VALUES (?, ?, ?, 'pending', NOW())
        ");
        
        $stmt->execute([
            $tenantId,
            $notification['type'],
            json_encode($notification)
        ]);
        
        // Add to real-time queue
        $this->redis->lpush("notifications:{$tenantId}", json_encode($notification));
        
        // Send email if configured
        $this->sendEmailNotification($tenantId, $notification);
        
        // Send webhook if configured
        $this->sendWebhookNotification($tenantId, $notification);
    }
    
    /**
     * Send email notification
     */
    private function sendEmailNotification(string $tenantId, array $notification): void
    {
        // Implementation for email sending
        // This would integrate with your email service provider
        error_log("Email notification sent to tenant {$tenantId}: " . json_encode($notification));
    }
    
    /**
     * Send webhook notification
     */
    private function sendWebhookNotification(string $tenantId, array $notification): void
    {
        // Implementation for webhook sending
        // This would send HTTP requests to tenant-configured webhooks
        error_log("Webhook notification sent to tenant {$tenantId}: " . json_encode($notification));
    }
}