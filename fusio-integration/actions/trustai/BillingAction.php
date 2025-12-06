<?php

namespace App\Action\TrustAI;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\ParametersInterface;
use Fusio\Engine\RequestInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Billing Action for Fusio
 * Handles billing, subscription, and payment operations
 */
class BillingAction extends ActionAbstract
{
    public function execute(RequestInterface $request, ParametersInterface $configuration, ContextInterface $context)
    {
        try {
            // Get TrustAI configuration
            $trustaiUrl = $configuration->get('trustai_url') ?: getenv('PAYMENT_GATEWAY_URL');
            $apiKey = $this->getApiKey($context);
            
            // Extract tenant information
            $tenantId = $this->getTenantId($context);
            
            // Get request data
            $requestData = $request->getBody();
            $method = strtolower($request->getMethod());
            $path = $request->getUri()->getPath();
            
            // Route billing operations
            if ($method === 'get' && $path === '/billing/') {
                return $this->getBillingInfo($trustaiUrl, $apiKey, $tenantId, $context);
            } elseif ($method === 'post' && strpos($path, '/billing/subscription') !== false) {
                return $this->manageSubscription($trustaiUrl, $apiKey, $tenantId, $requestData, $context);
            } elseif ($method === 'post' && strpos($path, '/billing/payment') !== false) {
                return $this->processPayment($trustaiUrl, $apiKey, $tenantId, $requestData, $context);
            } elseif ($method === 'get' && strpos($path, '/billing/usage') !== false) {
                return $this->getUsageBilling($trustaiUrl, $apiKey, $tenantId, $context);
            } else {
                return $this->response->json([
                    'success' => false,
                    'error' => 'Invalid billing operation'
                ], 400);
            }
            
        } catch (RequestException $e) {
            $this->logError($context, 'Billing API request failed: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Billing service temporarily unavailable',
                'details' => $e->getResponse() ? json_decode($e->getResponse()->getBody(), true) : null
            ], $e->getResponse() ? $e->getResponse()->getStatusCode() : 500);
        } catch (\Exception $e) {
            $this->logError($context, 'Billing action error: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Internal server error'
            ], 500);
        }
    }
    
    /**
     * Get billing information for tenant
     */
    private function getBillingInfo($trustaiUrl, $apiKey, $tenantId, ContextInterface $context)
    {
        $client = new Client();
        $response = $client->get($trustaiUrl . '/api/v1/billing/info', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logBillingOperation($context, 'read_billing_info', $tenantId);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'get_billing_info',
            'data' => $responseBody,
            'tenant_id' => $tenantId
        ]);
    }
    
    /**
     * Manage subscription (upgrade, downgrade, cancel)
     */
    private function manageSubscription($trustaiUrl, $apiKey, $tenantId, $requestData, ContextInterface $context)
    {
        // Validate subscription request
        $validation = $this->validateSubscriptionRequest($requestData);
        if (!$validation['valid']) {
            return $this->response->json([
                'success' => false,
                'error' => 'Invalid subscription request',
                'details' => $validation['errors']
            ], 400);
        }
        
        $client = new Client();
        $response = $client->post($trustaiUrl . '/api/v1/billing/subscription/manage', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'json' => $requestData,
            'timeout' => 30
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logBillingOperation($context, 'manage_subscription', $tenantId, $requestData);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'manage_subscription',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'message' => 'Subscription updated successfully'
        ]);
    }
    
    /**
     * Process payment
     */
    private function processPayment($trustaiUrl, $apiKey, $tenantId, $requestData, ContextInterface $context)
    {
        // Validate payment request
        $validation = $this->validatePaymentRequest($requestData);
        if (!$validation['valid']) {
            return $this->response->json([
                'success' => false,
                'error' => 'Invalid payment request',
                'details' => $validation['errors']
            ], 400);
        }
        
        // Add security headers for payment processing
        $headers = [
            'Authorization' => 'Bearer ' . $apiKey,
            'X-Tenant-ID' => $tenantId,
            'Content-Type' '=>' 'application/json',
            'X-Payment-Security' => 'true'
        ];
        
        $client = new Client();
        $response = $client->post($trustaiUrl . '/api/v1/billing/payment/process', [
            'headers' => $headers,
            'json' => $requestData,
            'timeout' => 45 // Longer timeout for payment processing
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logBillingOperation($context, 'process_payment', $tenantId, ['amount' => $requestData['amount'] ?? 'unknown']);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'process_payment',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'message' => 'Payment processed successfully'
        ]);
    }
    
    /**
     * Get usage-based billing information
     */
    private function getUsageBilling($trustaiUrl, $apiKey, $tenantId, ContextInterface $context)
    {
        $client = new Client();
        $response = $client->get($trustaiUrl . '/api/v1/billing/usage', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logBillingOperation($context, 'get_usage_billing', $tenantId);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'get_usage_billing',
            'data' => $responseBody,
            'tenant_id' => $tenantId
        ]);
    }
    
    /**
     * Validate subscription management request
     */
    private function validateSubscriptionRequest($data)
    {
        $validation = ['valid' => true, 'errors' => []];
        
        // Required fields
        if (!isset($data['action'])) {
            $validation['valid'] = false;
            $validation['errors'][] = "Action is required (upgrade, downgrade, cancel)";
        }
        
        // Validate action
        $validActions = ['upgrade', 'downgrade', 'cancel', 'reactivate'];
        if (isset($data['action']) && !in_array($data['action'], $validActions)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid action. Must be one of: " . implode(', ', $validActions);
        }
        
        // For upgrade/downgrade, new tier is required
        if (in_array($data['action'] ?? '', ['upgrade', 'downgrade']) && !isset($data['new_tier'])) {
            $validation['valid'] = false;
            $validation['errors'][] = "New tier is required for upgrade/downgrade actions";
        }
        
        // Validate tier
        $validTiers = ['starter', 'professional', 'enterprise', 'government', 'custom'];
        if (isset($data['new_tier']) && !in_array($data['new_tier'], $validTiers)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid tier. Must be one of: " . implode(', ', $validTiers);
        }
        
        return $validation;
    }
    
    /**
     * Validate payment request
     */
    private function validatePaymentRequest($data)
    {
        $validation = ['valid' => true, 'errors' => []];
        
        // Required fields
        $required = ['amount', 'currency', 'payment_method'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                $validation['valid'] = false;
                $validation['errors'][] = "Field '$field' is required";
            }
        }
        
        // Validate amount
        if (isset($data['amount']) && (!is_numeric($data['amount']) || $data['amount'] <= 0)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Amount must be a positive number";
        }
        
        // Validate currency
        $validCurrencies = ['USD', 'EUR', 'GBP', 'CAD', 'AUD'];
        if (isset($data['currency']) && !in_array($data['currency'], $validCurrencies)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid currency";
        }
        
        // Validate payment method
        $validMethods = ['credit_card', 'bank_transfer', 'paypal'];
        if (isset($data['payment_method']) && !in_array($data['payment_method'], $validMethods)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid payment method";
        }
        
        return $validation;
    }
    
    /**
     * Get API key from request or context
     */
    private function getApiKey(ContextInterface $context)
    {
        $request = $context->getRequest();
        $apiKey = $request->getHeader('Authorization');
        
        if (strpos($apiKey, 'Bearer ') === 0) {
            return substr($apiKey, 7);
        }
        
        return getenv('TRUSTAI_API_KEY') ?: 'default_trustai_key';
    }
    
    /**
     * Get tenant ID from request or context
     */
    private function getTenantId(ContextInterface $context)
    {
        $request = $context->getRequest();
        
        $tenantId = $request->getHeader('X-Tenant-ID');
        if ($tenantId) {
            return $tenantId;
        }
        
        $queryParams = $request->getUri()->getQueryParams();
        if (isset($queryParams['tenant_id'])) {
            return $queryParams['tenant_id'];
        }
        
        return 'default_tenant';
    }
    
    /**
     * Log billing operations for audit and security
     */
    private function logBillingOperation(ContextInterface $context, $operation, $tenantId, $details = null)
    {
        $logData = [
            'operation' => $operation,
            'tenant_id' => $tenantId,
            'timestamp' => date('c'),
            'type' => 'billing'
        ];
        
        if ($details) {
            $logData['details'] = $details;
        }
        
        error_log("TrustAI Billing Operation: " . json_encode($logData));
    }
    
    /**
     * Log errors for debugging
     */
    private function logError(ContextInterface $context, $message)
    {
        error_log("TrustAI Billing Error: " . $message);
    }
}