<?php

namespace TrustAI\Phase3\Monetization;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use PSX\Http\RequestInterface as HttpRequestInterface;
use PSX\Http\ResponseInterface as HttpResponseInterface;

/**
 * BillingIntegrationEngine
 * 
 * Comprehensive billing integration system for TrustAI monetization
 * Supports multiple payment gateways and billing models
 * 
 * Features:
 * - Multi-gateway payment processing
 * - Usage-based billing automation
 * - Subscription management
 * - Invoice generation
 * - Payment failure handling
 * - Revenue analytics
 * 
 * @author TrustAI Platform
 * @version 3.0.0
 */
class BillingIntegrationEngine extends ActionAbstract
{
    private $mysql;
    private $redis;
    private $stripe;
    private $paypal;
    private $aws_billing;
    
    public function __construct()
    {
        $this->initializeConnections();
        $this->initializePaymentGateways();
    }
    
    /**
     * Handle billing-related requests
     */
    public function handle(RequestInterface $request, ContextInterface $context, HttpRequestInterface $http, HttpResponseInterface $response): mixed
    {
        $action = $request->getParameter('action') ?? 'status';
        $tenantId = $this->getTenantId($request);
        
        switch ($action) {
            case 'create_subscription':
                return $this->createSubscription($request, $tenantId);
            
            case 'update_subscription':
                return $this->updateSubscription($request, $tenantId);
            
            case 'cancel_subscription':
                return $this->cancelSubscription($request, $tenantId);
            
            case 'create_payment':
                return $this->createPayment($request, $tenantId);
            
            case 'process_usage_billing':
                return $this->processUsageBilling($request, $tenantId);
            
            case 'generate_invoice':
                return $this->generateInvoice($request, $tenantId);
            
            case 'payment_history':
                return $this->getPaymentHistory($request, $tenantId);
            
            case 'billing_status':
                return $this->getBillingStatus($request, $tenantId);
            
            default:
                return $this->getBillingStatus($request, $tenantId);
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
    }
    
    /**
     * Initialize payment gateways
     */
    private function initializePaymentGateways(): void
    {
        // Stripe integration
        if (isset($_ENV['STRIPE_SECRET_KEY'])) {
            \Stripe\Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY']);
            $this->stripe = new \Stripe\StripeClient($_ENV['STRIPE_SECRET_KEY']);
        }
        
        // PayPal integration
        if (isset($_ENV['PAYPAL_CLIENT_ID'])) {
            $this->paypal = new \PayPalCheckoutSdk\Core\PayPalHttpClient(
                new \PayPalCheckoutSdk\Core\SandboxEnvironment(
                    $_ENV['PAYPAL_CLIENT_ID'],
                    $_ENV['PAYPAL_CLIENT_SECRET']
                )
            );
        }
        
        // AWS Billing (for enterprise customers)
        if (isset($_ENV['AWS_ACCESS_KEY_ID'])) {
            $this->aws_billing = new \Aws\Billing\BillingClient([
                'version' => 'latest',
                'region' => $_ENV['AWS_REGION'] ?? 'us-east-1',
                'credentials' => [
                    'key' => $_ENV['AWS_ACCESS_KEY_ID'],
                    'secret' => $_ENV['AWS_ACCESS_KEY_SECRET']
                ]
            ]);
        }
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
     * Create new subscription
     */
    public function createSubscription(RequestInterface $request, string $tenantId): array
    {
        $planId = $request->getParameter('plan_id');
        $paymentMethodId = $request->getParameter('payment_method_id');
        $gateway = $request->getParameter('gateway') ?? 'stripe';
        
        // Validate plan
        $plan = $this->getSubscriptionPlan($planId);
        if (!$plan) {
            throw new \InvalidArgumentException('Invalid subscription plan');
        }
        
        // Create subscription based on gateway
        switch ($gateway) {
            case 'stripe':
                return $this->createStripeSubscription($tenantId, $plan, $paymentMethodId);
            
            case 'paypal':
                return $this->createPayPalSubscription($tenantId, $plan, $paymentMethodId);
            
            case 'aws_billing':
                return $this->createAWSBillingSubscription($tenantId, $plan);
            
            default:
                throw new \InvalidArgumentException('Unsupported payment gateway');
        }
    }
    
    /**
     * Create Stripe subscription
     */
    private function createStripeSubscription(string $tenantId, array $plan, string $paymentMethodId): array
    {
        if (!$this->stripe) {
            throw new \Exception('Stripe not configured');
        }
        
        // Get or create customer
        $customer = $this->getOrCreateStripeCustomer($tenantId);
        
        try {
            // Create subscription
            $subscription = $this->stripe->subscriptions->create([
                'customer' => $customer['id'],
                'items' => [[
                    'price' => $plan['stripe_price_id'],
                    'quantity' => 1
                ]],
                'payment_behavior' => 'default_incomplete',
                'payment_settings' => ['save_default_payment_method' => 'on_subscription'],
                'expand' => ['latest_invoice.payment_intent']
            ]);
            
            // Update tenant record
            $this->updateTenantSubscription($tenantId, [
                'gateway' => 'stripe',
                'subscription_id' => $subscription->id,
                'plan_id' => $plan['id'],
                'status' => 'active'
            ]);
            
            // Record subscription creation
            $this->recordBillingEvent($tenantId, 'subscription_created', [
                'subscription_id' => $subscription->id,
                'plan_id' => $plan['id'],
                'gateway' => 'stripe'
            ]);
            
            return [
                'success' => true,
                'subscription_id' => $subscription->id,
                'client_secret' => $subscription->latest_invoice->payment_intent->client_secret,
                'status' => $subscription->status
            ];
            
        } catch (\Exception $e) {
            $this->recordBillingError($tenantId, 'subscription_creation_failed', $e->getMessage());
            throw new \Exception('Failed to create subscription: ' . $e->getMessage());
        }
    }
    
    /**
     * Create PayPal subscription
     */
    private function createPayPalSubscription(string $tenantId, array $plan, string $paymentMethodId): array
    {
        if (!$this->paypal) {
            throw new \Exception('PayPal not configured');
        }
        
        $request = new \PayPalCheckoutSdk\Subscriptions\SubscriptionsCreateRequest();
        $request->prefer("return=representation");
        
        $subscription = [
            'plan_id' => $plan['paypal_plan_id'],
            'application_context' => [
                'brand_name' => 'TrustAI Platform',
                'locale' => 'en-US',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'SUBSCRIBE_NOW',
                'payment_method' => [
                    'payer_selected' => 'PAYPAL',
                    'payee_preferred' => 'IMMEDIATE_PAYMENT_REQUIRED'
                ],
                'return_url' => $_ENV['PAYPAL_RETURN_URL'] ?? 'https://trustai.com/billing/success',
                'cancel_url' => $_ENV['PAYPAL_CANCEL_URL'] ?? 'https://trustai.com/billing/cancel'
            ]
        ];
        
        $request->body = $subscription;
        
        try {
            $response = $this->paypal->execute($request);
            
            if ($response->statusCode == 201) {
                // Update tenant record
                $this->updateTenantSubscription($tenantId, [
                    'gateway' => 'paypal',
                    'subscription_id' => $response->result->id,
                    'plan_id' => $plan['id'],
                    'status' => 'pending'
                ]);
                
                return [
                    'success' => true,
                    'subscription_id' => $response->result->id,
                    'approval_url' => $response->result->links[0]->href,
                    'status' => 'pending'
                ];
            } else {
                throw new \Exception('PayPal subscription creation failed');
            }
            
        } catch (\Exception $e) {
            $this->recordBillingError($tenantId, 'paypal_subscription_failed', $e->getMessage());
            throw new \Exception('Failed to create PayPal subscription: ' . $e->getMessage());
        }
    }
    
    /**
     * Create AWS Billing subscription
     */
    private function createAWSBillingSubscription(string $tenantId, array $plan): array
    {
        if (!$this->aws_billing) {
            throw new \Exception('AWS Billing not configured');
        }
        
        // For AWS Billing, we typically use Cost and Usage Reports
        // This is more complex and depends on AWS account setup
        $billingProfile = [
            'tenant_id' => $tenantId,
            'plan_id' => $plan['id'],
            'billing_method' => 'aws_usage_based',
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        // Store in database
        $stmt = $this->mysql->prepare("
            INSERT INTO aws_billing_profiles 
            (tenant_id, plan_id, status, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$tenantId, $plan['id'], 'active']);
        
        $billingProfile['id'] = $this->mysql->lastInsertId();
        
        // Update tenant subscription
        $this->updateTenantSubscription($tenantId, [
            'gateway' => 'aws_billing',
            'subscription_id' => $billingProfile['id'],
            'plan_id' => $plan['id'],
            'status' => 'active'
        ]);
        
        return [
            'success' => true,
            'billing_profile_id' => $billingProfile['id'],
            'status' => 'active'
        ];
    }
    
    /**
     * Process usage-based billing
     */
    public function processUsageBilling(RequestInterface $request, string $tenantId): array
    {
        $billingCycle = $request->getParameter('billing_cycle') ?? date('Y-m');
        $usageData = $this->getUsageData($tenantId, $billingCycle);
        $subscription = $this->getTenantSubscription($tenantId);
        
        if (!$subscription) {
            throw new \Exception('No active subscription found');
        }
        
        $invoice = $this->generateUsageInvoice($tenantId, $usageData, $subscription, $billingCycle);
        
        // Process payment based on gateway
        $paymentResult = $this->processPayment($tenantId, $invoice, $subscription['gateway']);
        
        if ($paymentResult['success']) {
            $this->markInvoicePaid($invoice['id']);
            $this->recordPaymentSuccess($tenantId, $paymentResult);
        } else {
            $this->handlePaymentFailure($tenantId, $paymentResult, $invoice);
        }
        
        return [
            'success' => $paymentResult['success'],
            'invoice_id' => $invoice['id'],
            'amount' => $invoice['total_amount'],
            'payment_status' => $paymentResult['success'] ? 'paid' : 'failed',
            'payment_details' => $paymentResult
        ];
    }
    
    /**
     * Generate usage invoice
     */
    private function generateUsageInvoice(string $tenantId, array $usageData, array $subscription, string $billingCycle): array
    {
        // Calculate costs
        $baseCost = $this->getPlanBaseCost($subscription['plan_id']);
        $usageCost = $this->calculateUsageCost($usageData);
        $totalCost = $baseCost + $usageCost;
        
        // Generate invoice
        $invoice = [
            'tenant_id' => $tenantId,
            'subscription_id' => $subscription['subscription_id'],
            'billing_cycle' => $billingCycle,
            'base_cost' => $baseCost,
            'usage_cost' => $usageCost,
            'total_amount' => $totalCost,
            'currency' => 'USD',
            'status' => 'pending',
            'due_date' => date('Y-m-d', strtotime('+30 days')),
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        // Store in database
        $stmt = $this->mysql->prepare("
            INSERT INTO invoices 
            (tenant_id, subscription_id, billing_cycle, base_cost, usage_cost, total_amount, currency, status, due_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $invoice['tenant_id'],
            $invoice['subscription_id'],
            $invoice['billing_cycle'],
            $invoice['base_cost'],
            $invoice['usage_cost'],
            $invoice['total_amount'],
            $invoice['currency'],
            $invoice['status'],
            $invoice['due_date']
        ]);
        
        $invoice['id'] = $this->mysql->lastInsertId();
        
        // Store line items
        $this->storeInvoiceLineItems($invoice['id'], $usageData);
        
        return $invoice;
    }
    
    /**
     * Process payment based on gateway
     */
    private function processPayment(string $tenantId, array $invoice, string $gateway): array
    {
        switch ($gateway) {
            case 'stripe':
                return $this->processStripePayment($tenantId, $invoice);
            
            case 'paypal':
                return $this->processPayPalPayment($tenantId, $invoice);
            
            case 'aws_billing':
                return $this->processAWSBillingPayment($tenantId, $invoice);
            
            default:
                throw new \Exception('Unsupported payment gateway');
        }
    }
    
    /**
     * Process Stripe payment
     */
    private function processStripePayment(string $tenantId, array $invoice): array
    {
        if (!$this->stripe) {
            return ['success' => false, 'error' => 'Stripe not configured'];
        }
        
        $subscription = $this->getTenantSubscription($tenantId);
        $customer = $this->getOrCreateStripeCustomer($tenantId);
        
        try {
            // Create payment intent
            $paymentIntent = $this->stripe->paymentIntents->create([
                'amount' => intval($invoice['total_amount'] * 100), // Convert to cents
                'currency' => $invoice['currency'],
                'customer' => $customer['id'],
                'metadata' => [
                    'invoice_id' => $invoice['id'],
                    'tenant_id' => $tenantId,
                    'billing_cycle' => $invoice['billing_cycle']
                ]
            ]);
            
            return [
                'success' => true,
                'payment_intent_id' => $paymentIntent->id,
                'client_secret' => $paymentIntent->client_secret,
                'amount' => $invoice['total_amount']
            ];
            
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * Get subscription plan details
     */
    private function getSubscriptionPlan(string $planId): ?array
    {
        $stmt = $this->mysql->prepare("
            SELECT * FROM subscription_plans WHERE id = ? AND status = 'active'
        ");
        $stmt->execute([$planId]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }
    
    /**
     * Get or create Stripe customer
     */
    private function getOrCreateStripeCustomer(string $tenantId): array
    {
        // Check if customer already exists
        $stmt = $this->mysql->prepare("
            SELECT stripe_customer_id FROM tenants WHERE id = ?
        ");
        $stmt->execute([$tenantId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if ($result && $result['stripe_customer_id']) {
            return $this->stripe->customers->retrieve($result['stripe_customer_id']);
        }
        
        // Create new customer
        $tenant = $this->getTenantDetails($tenantId);
        
        $customer = $this->stripe->customers->create([
            'email' => $tenant['email'],
            'name' => $tenant['company_name'],
            'metadata' => [
                'tenant_id' => $tenantId
            ]
        ]);
        
        // Update tenant record
        $stmt = $this->mysql->prepare("
            UPDATE tenants SET stripe_customer_id = ? WHERE id = ?
        ");
        $stmt->execute([$customer->id, $tenantId]);
        
        return $customer;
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
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Update tenant subscription
     */
    private function updateTenantSubscription(string $tenantId, array $subscriptionData): void
    {
        $fields = [];
        $values = [];
        
        foreach ($subscriptionData as $field => $value) {
            $fields[] = "$field = ?";
            $values[] = $value;
        }
        $values[] = $tenantId;
        
        $sql = "UPDATE tenants SET " . implode(', ', $fields) . " WHERE id = ?";
        $stmt = $this->mysql->prepare($sql);
        $stmt->execute($values);
    }
    
    /**
     * Get tenant subscription
     */
    private function getTenantSubscription(string $tenantId): ?array
    {
        $stmt = $this->mysql->prepare("
            SELECT * FROM tenants WHERE id = ?
        ");
        $stmt->execute([$tenantId]);
        $tenant = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if (!$tenant) {
            return null;
        }
        
        // Get plan details
        $stmt = $this->mysql->prepare("
            SELECT * FROM subscription_plans WHERE tier_name = ?
        ");
        $stmt->execute([$tenant['subscription_tier']]);
        $plan = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return array_merge($tenant, ['plan' => $plan]);
    }
    
    /**
     * Get usage data for billing cycle
     */
    private function getUsageData(string $tenantId, string $billingCycle): array
    {
        $stmt = $this->mysql->prepare("
            SELECT 
                endpoint,
                method,
                COUNT(*) as request_count,
                SUM(cost) as total_cost,
                AVG(response_time) as avg_response_time,
                SUM(request_size) as total_size
            FROM usage_billing 
            WHERE tenant_id = ? 
            AND DATE_FORMAT(created_at, '%Y-%m') = ?
            GROUP BY endpoint, method
        ");
        $stmt->execute([$tenantId, $billingCycle]);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Calculate usage cost
     */
    private function calculateUsageCost(array $usageData): float
    {
        $totalCost = 0.0;
        
        foreach ($usageData as $usage) {
            $totalCost += $usage['total_cost'];
        }
        
        return $totalCost;
    }
    
    /**
     * Get plan base cost
     */
    private function getPlanBaseCost(string $planId): float
    {
        $stmt = $this->mysql->prepare("
            SELECT monthly_price FROM subscription_plans WHERE id = ?
        ");
        $stmt->execute([$planId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return $result['monthly_price'] ?? 0.0;
    }
    
    /**
     * Store invoice line items
     */
    private function storeInvoiceLineItems(int $invoiceId, array $usageData): void
    {
        foreach ($usageData as $usage) {
            $stmt = $this->mysql->prepare("
                INSERT INTO invoice_line_items 
                (invoice_id, description, quantity, unit_price, total_price, created_at) 
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $invoiceId,
                "API usage: {$usage['endpoint']} ({$usage['method']}) - {$usage['request_count']} requests",
                $usage['request_count'],
                $usage['total_cost'] / $usage['request_count'],
                $usage['total_cost']
            ]);
        }
    }
    
    /**
     * Record billing event
     */
    private function recordBillingEvent(string $tenantId, string $eventType, array $eventData): void
    {
        $stmt = $this->mysql->prepare("
            INSERT INTO billing_events 
            (tenant_id, event_type, event_data, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $tenantId,
            $eventType,
            json_encode($eventData)
        ]);
    }
    
    /**
     * Record billing error
     */
    private function recordBillingError(string $tenantId, string $errorType, string $errorMessage): void
    {
        $stmt = $this->mysql->prepare("
            INSERT INTO billing_errors 
            (tenant_id, error_type, error_message, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        
        $stmt->execute([$tenantId, $errorType, $errorMessage]);
    }
    
    /**
     * Get billing status
     */
    public function getBillingStatus(RequestInterface $request, string $tenantId): array
    {
        $subscription = $this->getTenantSubscription($tenantId);
        $recentUsage = $this->getRecentUsage($tenantId);
        $outstandingInvoices = $this->getOutstandingInvoices($tenantId);
        
        return [
            'tenant_id' => $tenantId,
            'subscription' => [
                'tier' => $subscription['subscription_tier'] ?? 'free',
                'status' => $subscription['subscription_status'] ?? 'inactive',
                'gateway' => $subscription['gateway'] ?? null,
                'subscription_id' => $subscription['subscription_id'] ?? null,
                'renewal_date' => $subscription['renewal_date'] ?? null
            ],
            'usage' => [
                'current_month_requests' => $recentUsage['total_requests'],
                'current_month_cost' => $recentUsage['total_cost'],
                'limit_requests' => $recentUsage['limit_requests'],
                'limit_cost' => $recentUsage['limit_cost']
            ],
            'billing' => [
                'outstanding_invoices' => count($outstandingInvoices),
                'total_outstanding' => array_sum(array_column($outstandingInvoices, 'total_amount'))
            ]
        ];
    }
    
    /**
     * Get recent usage summary
     */
    private function getRecentUsage(string $tenantId): array
    {
        $stmt = $this->mysql->prepare("
            SELECT 
                COUNT(*) as total_requests,
                SUM(cost) as total_cost,
                MAX(created_at) as last_usage
            FROM usage_billing 
            WHERE tenant_id = ? 
            AND DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m')
        ");
        $stmt->execute([$tenantId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        // Get limits
        $limits = $this->getTenantLimits($tenantId);
        
        return array_merge($result, $limits);
    }
    
    /**
     * Get tenant limits
     */
    private function getTenantLimits(string $tenantId): array
    {
        $stmt = $this->mysql->prepare("
            SELECT monthly_request_limit, monthly_cost_limit 
            FROM subscription_tiers st
            JOIN tenants t ON t.subscription_tier = st.tier_name
            WHERE t.id = ?
        ");
        $stmt->execute([$tenantId]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return [
            'limit_requests' => $result['monthly_request_limit'] ?? 1000,
            'limit_cost' => $result['monthly_cost_limit'] ?? 10.0
        ];
    }
    
    /**
     * Get outstanding invoices
     */
    private function getOutstandingInvoices(string $tenantId): array
    {
        $stmt = $this->mysql->prepare("
            SELECT * FROM invoices 
            WHERE tenant_id = ? AND status = 'pending'
            ORDER BY created_at DESC
        ");
        $stmt->execute([$tenantId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}