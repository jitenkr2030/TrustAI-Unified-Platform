<?php

namespace TrustAI\Phase3\Monetization;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use PSX\Http\RequestInterface as HttpRequestInterface;
use PSX\Http\ResponseInterface as HttpResponseInterface;

/**
 * PartnerProgramEngine
 * 
 * Comprehensive partner program management system
 * Handles technology partner integrations, API marketplace, and monetization
 * 
 * Features:
 * - Partner onboarding and verification
 * - API marketplace management
 * - Revenue sharing automation
 * - Partner analytics and reporting
 * - Integration marketplace
 * - White-label solutions
 * 
 * @author TrustAI Platform
 * @version 3.0.0
 */
class PartnerProgramEngine extends ActionAbstract
{
    private $mysql;
    private $redis;
    private $stripe;
    private $fileStorage;
    
    public function __construct()
    {
        $this->initializeConnections();
        $this->initializeStripe();
    }
    
    /**
     * Handle partner program requests
     */
    public function handle(RequestInterface $request, ContextInterface $context, HttpRequestInterface $http, HttpResponseInterface $response): mixed
    {
        $action = $request->getParameter('action') ?? 'status';
        $partnerId = $this->getPartnerId($request);
        
        switch ($action) {
            case 'register_partner':
                return $this->registerPartner($request, $partnerId);
            
            case 'verify_partner':
                return $this->verifyPartner($request, $partnerId);
            
            case 'create_marketplace_app':
                return $this->createMarketplaceApp($request, $partnerId);
            
            case 'publish_app':
                return $this->publishApp($request, $partnerId);
            
            case 'update_app':
                return $this->updateApp($request, $partnerId);
            
            case 'get_revenue_share':
                return $this->getRevenueShare($request, $partnerId);
            
            case 'process_payouts':
                return $this->processPayouts($request, $partnerId);
            
            case 'get_partner_analytics':
                return $this->getPartnerAnalytics($request, $partnerId);
            
            case 'create_whitelabel':
                return $this->createWhiteLabelSolution($request, $partnerId);
            
            case 'manage_integrations':
                return $this->managePartnerIntegrations($request, $partnerId);
            
            case 'partner_dashboard':
                return $this->getPartnerDashboard($request, $partnerId);
            
            default:
                return $this->getPartnerStatus($request, $partnerId);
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
        
        // Initialize file storage
        $this->fileStorage = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $_ENV['AWS_REGION'] ?? 'us-east-1',
            'credentials' => [
                'key' => $_ENV['AWS_ACCESS_KEY_ID'] ?? '',
                'secret' => $_ENV['AWS_ACCESS_KEY_SECRET'] ?? ''
            ]
        ]);
    }
    
    /**
     * Initialize Stripe for payments
     */
    private function initializeStripe(): void
    {
        if (isset($_ENV['STRIPE_SECRET_KEY'])) {
            \Stripe\Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY']);
            $this->stripe = new \Stripe\StripeClient($_ENV['STRIPE_SECRET_KEY']);
        }
    }
    
    /**
     * Get partner ID from request
     */
    private function getPartnerId(RequestInterface $request): string
    {
        $apiKey = $request->getHeader('X-API-Key');
        if ($apiKey) {
            return substr($apiKey, 0, 8);
        }
        return $request->getHeader('X-Partner-ID') ?? 'anonymous';
    }
    
    /**
     * Register new partner
     */
    public function registerPartner(RequestInterface $request, string $partnerId): array
    {
        $partnerData = [
            'company_name' => $request->getParameter('company_name'),
            'contact_email' => $request->getParameter('contact_email'),
            'contact_name' => $request->getParameter('contact_name'),
            'website' => $request->getParameter('website'),
            'partner_type' => $request->getParameter('partner_type'), // technology, reseller, integration
            'business_category' => $request->getParameter('business_category'),
            'revenue_model' => $request->getParameter('revenue_model'), // subscription, usage, one_time
            'target_market' => $request->getParameter('target_market'),
            'integration_requirements' => $request->getParameter('integration_requirements'),
            'expected_monthly_volume' => $request->getParameter('expected_monthly_volume')
        ];
        
        // Validate required fields
        $this->validatePartnerData($partnerData);
        
        // Check for duplicate registration
        if ($this->isDuplicatePartner($partnerData['contact_email'])) {
            throw new \InvalidArgumentException('Partner already registered with this email');
        }
        
        // Create partner record
        $stmt = $this->mysql->prepare("
            INSERT INTO partners 
            (id, company_name, contact_email, contact_name, website, partner_type, business_category, 
             revenue_model, target_market, integration_requirements, expected_monthly_volume, 
             status, registration_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW(), NOW())
        ");
        
        $stmt->execute([
            $partnerId,
            $partnerData['company_name'],
            $partnerData['contact_email'],
            $partnerData['contact_name'],
            $partnerData['website'],
            $partnerData['partner_type'],
            $partnerData['business_category'],
            $partnerData['revenue_model'],
            $partnerData['target_market'],
            $partnerData['integration_requirements'],
            $partnerData['expected_monthly_volume']
        ]);
        
        // Create partner profile
        $this->createPartnerProfile($partnerId, $partnerData);
        
        // Generate API credentials
        $credentials = $this->generatePartnerCredentials($partnerId);
        
        // Start verification process
        $verificationId = $this->startVerificationProcess($partnerId);
        
        // Send welcome email
        $this->sendPartnerWelcomeEmail($partnerId, $credentials);
        
        // Log registration
        $this->logPartnerActivity($partnerId, 'partner_registered', $partnerData);
        
        return [
            'success' => true,
            'partner_id' => $partnerId,
            'status' => 'pending_verification',
            'verification_id' => $verificationId,
            'api_credentials' => $credentials,
            'next_steps' => [
                'Complete business verification',
                'Submit integration documentation',
                'Pass technical review',
                'Sign partnership agreement'
            ]
        ];
    }
    
    /**
     * Verify partner
     */
    public function verifyPartner(RequestInterface $request, string $partnerId): array
    {
        $verificationData = [
            'business_verification' => $request->getParameter('business_verification'),
            'technical_review' => $request->getParameter('technical_review'),
            'legal_review' => $request->getParameter('legal_review'),
            'financial_review' => $request->getParameter('financial_review')
        ];
        
        $partner = $this->getPartnerDetails($partnerId);
        if (!$partner) {
            throw new \InvalidArgumentException('Partner not found');
        }
        
        // Perform verification checks
        $verificationResults = $this->performVerificationChecks($partnerId, $verificationData);
        
        if ($verificationResults['passed']) {
            // Activate partner
            $this->activatePartner($partnerId);
            
            // Setup partner environment
            $this->setupPartnerEnvironment($partnerId);
            
            // Grant initial access
            $this->grantPartnerAccess($partnerId);
            
            // Send activation notification
            $this->sendPartnerActivationNotification($partnerId);
            
            return [
                'success' => true,
                'partner_id' => $partnerId,
                'status' => 'active',
                'verification_passed' => true,
                'activation_date' => date('Y-m-d H:i:s'),
                'access_granted' => true
            ];
        } else {
            // Store verification feedback
            $this->storeVerificationFeedback($partnerId, $verificationResults);
            
            // Send rejection notification
            $this->sendPartnerRejectionNotification($partnerId, $verificationResults);
            
            return [
                'success' => false,
                'partner_id' => $partnerId,
                'status' => 'rejected',
                'verification_passed' => false,
                'feedback' => $verificationResults['feedback']
            ];
        }
    }
    
    /**
     * Create marketplace app
     */
    public function createMarketplaceApp(RequestInterface $request, string $partnerId): array
    {
        $appData = [
            'name' => $request->getParameter('name'),
            'description' => $request->getParameter('description'),
            'category' => $request->getParameter('category'),
            'pricing_model' => $request->getParameter('pricing_model'), // free, subscription, usage_based
            'price' => $request->getParameter('price'),
            'features' => $request->getParameter('features'),
            'documentation_url' => $request->getParameter('documentation_url'),
            'support_email' => $request->getParameter('support_email'),
            'integration_type' => $request->getParameter('integration_type'), // api, webhook, sdk
            'api_spec' => $request->getParameter('api_spec'),
            'screenshots' => $request->getParameter('screenshots'),
            'demo_url' => $request->getParameter('demo_url')
        ];
        
        // Validate partner status
        $partner = $this->getPartnerDetails($partnerId);
        if ($partner['status'] !== 'active') {
            throw new \InvalidArgumentException('Partner must be verified to create apps');
        }
        
        // Create app record
        $appId = $this->generateAppId();
        
        $stmt = $this->mysql->prepare("
            INSERT INTO marketplace_apps 
            (id, partner_id, name, description, category, pricing_model, price, features,
             documentation_url, support_email, integration_type, api_spec, screenshots,
             demo_url, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', NOW())
        ");
        
        $stmt->execute([
            $appId,
            $partnerId,
            $appData['name'],
            $appData['description'],
            $appData['category'],
            $appData['pricing_model'],
            $appData['price'],
            json_encode($appData['features']),
            $appData['documentation_url'],
            $appData['support_email'],
            $appData['integration_type'],
            json_encode($appData['api_spec']),
            json_encode($appData['screenshots']),
            $appData['demo_url']
        ]);
        
        // Store app assets
        $this->storeAppAssets($appId, $appData);
        
        // Create app analytics tracking
        $this->createAppAnalytics($appId);
        
        // Log app creation
        $this->logPartnerActivity($partnerId, 'app_created', ['app_id' => $appId, 'app_name' => $appData['name']]);
        
        return [
            'success' => true,
            'app_id' => $appId,
            'partner_id' => $partnerId,
            'status' => 'draft',
            'app_name' => $appData['name'],
            'next_steps' => [
                'Complete app testing',
                'Submit for review',
                'Address any review feedback',
                'Publish to marketplace'
            ]
        ];
    }
    
    /**
     * Publish app to marketplace
     */
    public function publishApp(RequestInterface $request, string $partnerId): array
    {
        $appId = $request->getParameter('app_id');
        
        // Validate app ownership
        if (!$this->validateAppOwnership($appId, $partnerId)) {
            throw new \InvalidArgumentException('App not found or access denied');
        }
        
        // Perform pre-publication checks
        $checks = $this->performPublicationChecks($appId);
        
        if (!$checks['passed']) {
            return [
                'success' => false,
                'app_id' => $appId,
                'publication_passed' => false,
                'issues' => $checks['issues']
            ];
        }
        
        // Update app status
        $stmt = $this->mysql->prepare("
            UPDATE marketplace_apps 
            SET status = 'published', published_at = NOW(), last_updated = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$appId]);
        
        // Index app in search
        $this->indexAppForSearch($appId);
        
        // Send publication notification
        $this->sendAppPublicationNotification($partnerId, $appId);
        
        // Log publication
        $this->logPartnerActivity($partnerId, 'app_published', ['app_id' => $appId]);
        
        return [
            'success' => true,
            'app_id' => $appId,
            'partner_id' => $partnerId,
            'status' => 'published',
            'published_at' => date('Y-m-d H:i:s'),
            'marketplace_url' => $this->getMarketplaceAppUrl($appId)
        ];
    }
    
    /**
     * Get revenue share information
     */
    public function getRevenueShare(RequestInterface $request, string $partnerId): array
    {
        $period = $request->getParameter('period') ?? 'current_month';
        
        // Get partner revenue data
        $revenueData = $this->calculatePartnerRevenue($partnerId, $period);
        
        // Calculate revenue share
        $revenueShare = $this->calculateRevenueShare($partnerId, $revenueData);
        
        // Get payout history
        $payoutHistory = $this->getPayoutHistory($partnerId, $period);
        
        // Calculate projected earnings
        $projectedEarnings = $this->calculateProjectedEarnings($partnerId);
        
        return [
            'partner_id' => $partnerId,
            'period' => $period,
            'revenue_share_rate' => $revenueShare['rate'],
            'gross_revenue' => $revenueData['gross_revenue'],
            'platform_fee' => $revenueData['platform_fee'],
            'net_revenue' => $revenueData['net_revenue'],
            'partner_share' => $revenueShare['partner_share'],
            'pending_payout' => $revenueShare['pending_payout'],
            'total_earned' => $revenueShare['total_earned'],
            'payout_history' => $payoutHistory,
            'projected_earnings' => $projectedEarnings
        ];
    }
    
    /**
     * Process partner payouts
     */
    public function processPayouts(RequestInterface $request, string $partnerId): array
    {
        $period = $request->getParameter('period') ?? date('Y-m');
        $payoutMethod = $request->getParameter('payout_method') ?? 'bank_transfer';
        
        // Calculate payout amount
        $payoutAmount = $this->calculatePayoutAmount($partnerId, $period);
        
        if ($payoutAmount <= 0) {
            return [
                'success' => false,
                'partner_id' => $partnerId,
                'message' => 'No payout available for this period',
                'payout_amount' => 0
            ];
        }
        
        // Process payout based on method
        switch ($payoutMethod) {
            case 'bank_transfer':
                $result = $this->processBankTransferPayout($partnerId, $payoutAmount, $period);
                break;
            
            case 'paypal':
                $result = $this->processPayPalPayout($partnerId, $payoutAmount, $period);
                break;
            
            case 'stripe':
                $result = $this->processStripePayout($partnerId, $payoutAmount, $period);
                break;
            
            default:
                throw new \InvalidArgumentException('Unsupported payout method');
        }
        
        if ($result['success']) {
            // Record payout
            $this->recordPayout($partnerId, $payoutAmount, $period, $payoutMethod, $result['transaction_id']);
            
            // Send payout notification
            $this->sendPayoutNotification($partnerId, $payoutAmount, $period);
        }
        
        return [
            'success' => $result 'partner_id' => $partnerId['success'],
           ,
            'payout_amount' => $payoutAmount,
            'payout_method' => $payoutMethod,
            'transaction_id' => $result['transaction_id'] ?? null,
            'payout_date' => $result['success'] ? date('Y-m-d H:i:s') : null,
            'message' => $result['message'] ?? 'Payout processed successfully'
        ];
    }
    
    /**
     * Get partner analytics
     */
    public function getPartnerAnalytics(RequestInterface $request, string $partnerId): array
    {
        $period = $request->getParameter('period') ?? '30_days';
        $metrics = $request->getParameter('metrics') ?? 'all';
        
        // Get app performance data
        $appAnalytics = $this->getAppAnalytics($partnerId, $period);
        
        // Get revenue analytics
        $revenueAnalytics = $this->getRevenueAnalytics($partnerId, $period);
        
        // Get user engagement data
        $engagementAnalytics = $this->getEngagementAnalytics($partnerId, $period);
        
        // Get conversion funnel data
        $conversionAnalytics = $this->getConversionAnalytics($partnerId, $period);
        
        return [
            'partner_id' => $partnerId,
            'period' => $period,
            'summary' => [
                'total_apps' => count($appAnalytics['apps']),
                'total_installations' => $appAnalytics['total_installations'],
                'total_revenue' => $revenueAnalytics['total_revenue'],
                'avg_rating' => $appAnalytics['avg_rating'],
                'active_users' => $engagementAnalytics['active_users']
            ],
            'app_performance' => $appAnalytics,
            'revenue_trends' => $revenueAnalytics,
            'user_engagement' => $engagementAnalytics,
            'conversion_funnel' => $conversionAnalytics,
            'recommendations' => $this->generateAnalyticsRecommendations($partnerId, $appAnalytics, $revenueAnalytics)
        ];
    }
    
    /**
     * Create white-label solution
     */
    public function createWhiteLabelSolution(RequestInterface $request, string $partnerId): array
    {
        $whiteLabelData = [
            'brand_name' => $request->getParameter('brand_name'),
            'custom_domain' => $request->getParameter('custom_domain'),
            'logo_url' => $request->getParameter('logo_url'),
            'color_scheme' => $request->getParameter('color_scheme'),
            'custom_css' => $request->getParameter('custom_css'),
            'custom_features' => $request->getParameter('custom_features'),
            'branding_guidelines' => $request->getParameter('branding_guidelines')
        ];
        
        // Validate partner eligibility for white-label
        $partner = $this->getPartnerDetails($partnerId);
        if ($partner['partner_type'] !== 'technology' || $partner['status'] !== 'active') {
            throw new \InvalidArgumentException('White-label solutions available for active technology partners only');
        }
        
        // Generate white-label configuration
        $configId = $this->generateWhiteLabelConfigId();
        
        // Store configuration
        $stmt = $this->mysql->prepare("
            INSERT INTO white_label_configs 
            (id, partner_id, brand_name, custom_domain, logo_url, color_scheme,
             custom_css, custom_features, branding_guidelines, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        
        $stmt->execute([
            $configId,
            $partnerId,
            $whiteLabelData['brand_name'],
            $whiteLabelData['custom_domain'],
            $whiteLabelData['logo_url'],
            json_encode($whiteLabelData['color_scheme']),
            $whiteLabelData['custom_css'],
            json_encode($whiteLabelData['custom_features']),
            $whiteLabelData['branding_guidelines']
        ]);
        
        // Setup custom domain (if provided)
        if ($whiteLabelData['custom_domain']) {
            $this->setupCustomDomain($configId, $whiteLabelData['custom_domain']);
        }
        
        // Generate white-label assets
        $assets = $this->generateWhiteLabelAssets($configId, $whiteLabelData);
        
        // Log white-label creation
        $this->logPartnerActivity($partnerId, 'white_label_created', ['config_id' => $configId]);
        
        return [
            'success' => true,
            'config_id' => $configId,
            'partner_id' => $partnerId,
            'status' => 'pending_setup',
            'white_label_url' => $this->getWhiteLabelUrl($configId),
            'assets' => $assets,
            'setup_instructions' => $this->getWhiteLabelSetupInstructions($configId)
        ];
    }
    
    /**
     * Manage partner integrations
     */
    public function managePartnerIntegrations(RequestInterface $request, string $partnerId): array
    {
        $action = $request->getParameter('integration_action') ?? 'list';
        
        switch ($action) {
            case 'list':
                return $this->listPartnerIntegrations($partnerId);
            
            case 'create':
                return $this->createPartnerIntegration($request, $partnerId);
            
            case 'update':
                return $this->updatePartnerIntegration($request, $partnerId);
            
            case 'test':
                return $this->testPartnerIntegration($request, $partnerId);
            
            case 'deactivate':
                return $this->deactivatePartnerIntegration($request, $partnerId);
            
            default:
                return $this->listPartnerIntegrations($partnerId);
        }
    }
    
    /**
     * Get partner dashboard
     */
    public function getPartnerDashboard(RequestInterface $request, string $partnerId): array
    {
        $partner = $this->getPartnerDetails($partnerId);
        
        if (!$partner) {
            throw new \InvalidArgumentException('Partner not found');
        }
        
        // Get dashboard metrics
        $metrics = $this->getDashboardMetrics($partnerId);
        
        // Get recent activity
        $recentActivity = $this->getRecentPartnerActivity($partnerId);
        
        // Get pending tasks
        $pendingTasks = $this->getPendingPartnerTasks($partnerId);
        
        // Get revenue summary
        $revenueSummary = $this->getRevenueSummary($partnerId);
        
        return [
            'partner_info' => [
                'partner_id' => $partnerId,
                'company_name' => $partner['company_name'],
                'partner_type' => $partner['partner_type'],
                'status' => $partner['status'],
                'member_since' => $partner['registration_date']
            ],
            'dashboard_metrics' => $metrics,
            'revenue_summary' => $revenueSummary,
            'recent_activity' => $recentActivity,
            'pending_tasks' => $pendingTasks,
            'quick_actions' => $this->getQuickActions($partnerId),
            'alerts' => $this->getPartnerAlerts($partnerId)
        ];
    }
    
    /**
     * Validate partner data
     */
    private function validatePartnerData(array $data): void
    {
        $required = ['company_name', 'contact_email', 'contact_name', 'partner_type'];
        
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new \InvalidArgumentException("Field '{$field}' is required");
            }
        }
        
        // Validate email format
        if (!filter_var($data['contact_email'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email format');
        }
        
        // Validate partner type
        $validTypes = ['technology', 'reseller', 'integration'];
        if (!in_array($data['partner_type'], $validTypes)) {
            throw new \InvalidArgumentException('Invalid partner type');
        }
    }
    
    /**
     * Check for duplicate partner registration
     */
    private function isDuplicatePartner(string $email): bool
    {
        $stmt = $this->mysql->prepare("
            SELECT id FROM partners WHERE contact_email = ?
        ");
        $stmt->execute([$email]);
        return $stmt->fetch() !== false;
    }
    
    /**
     * Get partner details
     */
    private function getPartnerDetails(string $partnerId): ?array
    {
        $stmt = $this->mysql->prepare("
            SELECT * FROM partners WHERE id = ?
        ");
        $stmt->execute([$partnerId]);
        $partner = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return $partner ?: null;
    }
    
    /**
     * Generate unique app ID
     */
    private function generateAppId(): string
    {
        return 'app_' . uniqid() . '_' . substr(md5(uniqid()), 0, 8);
    }
    
    /**
     * Calculate partner revenue
     */
    private function calculatePartnerRevenue(string $partnerId, string $period): array
    {
        // Implementation for revenue calculation
        // This would aggregate all revenue from partner's apps
        
        $startDate = $this->getPeriodStartDate($period);
        $endDate = $this->getPeriodEndDate($period);
        
        $stmt = $this->mysql->prepare("
            SELECT 
                SUM(amount) as gross_revenue,
                SUM(platform_fee) as platform_fee,
                SUM(amount - platform_fee) as net_revenue
            FROM partner_revenue 
            WHERE partner_id = ? 
            AND created_at BETWEEN ? AND ?
        ");
        
        $stmt->execute([$partnerId, $startDate, $endDate]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return [
            'gross_revenue' => (float)($result['gross_revenue'] ?? 0),
            'platform_fee' => (float)($result['platform_fee'] ?? 0),
            'net_revenue' => (float)($result['net_revenue'] ?? 0)
        ];
    }
    
    /**
     * Calculate revenue share
     */
    private function calculateRevenueShare(string $partnerId, array $revenueData): array
    {
        // Get partner revenue share rate
        $partner = $this->getPartnerDetails($partnerId);
        $shareRate = $this->getPartnerShareRate($partner);
        
        $partnerShare = $revenueData['net_revenue'] * ($shareRate / 100);
        
        // Calculate pending payouts
        $pendingPayout = $this->getPendingPayoutAmount($partnerId);
        
        return [
            'rate' => $shareRate,
            'partner_share' => $partnerShare,
            'pending_payout' => $pendingPayout,
            'total_earned' => $this->getTotalPartnerEarnings($partnerId)
        ];
    }
    
    /**
     * Get period start date
     */
    private function getPeriodStartDate(string $period): string
    {
        switch ($period) {
            case 'current_month':
                return date('Y-m-01');
            case 'last_month':
                return date('Y-m-01', strtotime('-1 month'));
            case 'last_30_days':
                return date('Y-m-d', strtotime('-30 days'));
            default:
                return date('Y-m-01');
        }
    }
    
    /**
     * Get period end date
     */
    private function getPeriodEndDate(string $period): string
    {
        switch ($period) {
            case 'current_month':
                return date('Y-m-t');
            case 'last_month':
                return date('Y-m-t', strtotime('-1 month'));
            case 'last_30_days':
                return date('Y-m-d');
            default:
                return date('Y-m-t');
        }
    }
    
    /**
     * Log partner activity
     */
    private function logPartnerActivity(string $partnerId, string $activity, array $data = []): void
    {
        $stmt = $this->mysql->prepare("
            INSERT INTO partner_activity_log 
            (partner_id, activity_type, activity_data, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        
        $stmt->execute([$partnerId, $activity, json_encode($data)]);
    }
}