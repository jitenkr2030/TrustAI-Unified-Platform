<?php

namespace App\Action\TrustAI;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\ParametersInterface;
use Fusio\Engine\RequestInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Financial Module Action for Fusio
 * Handles financial services-specific API requests
 */
class FinancialAction extends ActionAbstract
{
    public function execute(RequestInterface $request, ParametersInterface $configuration, ContextInterface $context)
    {
        try {
            // Get TrustAI configuration
            $trustaiUrl = $configuration->get('trustai_url') ?: getenv('FINANCIAL_MODULE_URL');
            $apiKey = $this->getApiKey($context);
            
            // Extract tenant information
            $tenantId = $this->getTenantId($context);
            
            // Get request data
            $requestData = $request->getBody();
            $method = strtolower($request->getMethod());
            $path = $request->getUri()->getPath();
            
            // Validate financial request compliance
            $complianceCheck = $this->validateFinancialCompliance($requestData, $tenantId);
            if (!$complianceCheck['valid']) {
                return $this->response->json([
                    'success' => false,
                    'error' => 'Compliance validation failed',
                    'details' => $complianceCheck
                ], 400);
            }
            
            // Build financial-specific endpoint
            $endpoint = $this->buildFinancialEndpoint($method, $path, $requestData);
            
            // Add financial compliance headers
            $headers = [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json',
                'X-Industry' => 'financial',
                'X-Compliance-Framework' => 'FINRA,SOC2,PCI_DSS'
            ];
            
            // Make request to TrustAI Financial Module
            $client = new Client();
            $response = $client->post($trustaiUrl . $endpoint, [
                'headers' => $headers,
                'json' => $requestData,
                'timeout' => 30
            ]);
            
            $responseBody = json_decode($response->getBody(), true);
            
            // Log usage for analytics and regulatory compliance
            $this->logFinancialUsage($context, $tenantId, $method, $path, $response->getStatusCode(), $requestData);
            
            // Return standardized response
            return $this->response->json([
                'success' => true,
                'industry' => 'financial',
                'compliance_status' => $responseBody['compliance_status'] ?? 'compliant',
                'data' => $responseBody,
                'tenant_id' => $tenantId,
                'timestamp' => date('c'),
                'audit_trail_id' => $responseBody['audit_trail_id'] ?? null
            ], $response->getStatusCode());
            
        } catch (RequestException $e) {
            $this->logError($context, 'Financial API request failed: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Financial service temporarily unavailable',
                'details' => $e->getResponse() ? json_decode($e->getResponse()->getBody(), true) : null
            ], $e->getResponse() ? $e->getResponse()->getStatusCode() : 500);
        } catch (\Exception $e) {
            $this->logError($context, 'Financial action error: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Internal server error'
            ], 500);
        }
    }
    
    /**
     * Build financial-specific endpoint based on request
     */
    private function buildFinancialEndpoint($method, $path, $data)
    {
        // Map common financial workflows
        $endpointMappings = [
            'GET /financial/' => '/api/v1/financialcapabilities',
            'POST /financial/' => '/api/v1/financialprocess',
            'POST /financial/fraud' => '/api/v1/financial/fraud/detect',
            'POST /financial/risk' => '/api/v1/financial/risk/assess',
            'POST /financial/compliance' => '/api/v1/financial/compliance/finra',
            'GET /financial/audit' => '/api/v1/financial/audit/transactions',
            'POST /financial/kyc' => '/api/v1/financial/kyc/verify',
            'POST /financial/trading' => '/api/v1/financial/trading/analyze'
        ];
        
        $key = $method . ' ' . $path;
        
        if (isset($endpointMappings[$key])) {
            return $endpointMappings[$key];
        }
        
        // Default financial endpoint
        return '/api/v1/financial' . $path;
    }
    
    /**
     * Validate financial compliance requirements
     */
    private function validateFinancialCompliance($requestData, $tenantId)
    {
        // Basic compliance validation
        $validation = [
            'valid' => true,
            'checks' => [],
            'warnings' => []
        ];
        
        // Check for required financial data fields
        if (isset($requestData['transaction_data'])) {
            $transactionData = $requestData['transaction_data'];
            
            // Validate transaction amount (positive values)
            if (isset($transactionData['amount']) && $transactionData['amount'] <= 0) {
                $validation['valid'] = false;
                $validation['checks'][] = 'Invalid transaction amount';
            }
            
            // Check for suspicious transaction patterns
            if (isset($transactionData['amount']) && $transactionData['amount'] > 10000) {
                $validation['warnings'][] = 'High-value transaction detected';
            }
        }
        
        // Log compliance check for audit trail
        error_log(sprintf(
            "Financial Compliance Check: Tenant=%s, Valid=%s, Warnings=%s",
            $tenantId,
            $validation['valid'] ? 'true' : 'false',
            count($validation['warnings'])
        ));
        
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
     * Log financial usage for regulatory compliance
     */
    private function logFinancialUsage(ContextInterface $context, $tenantId, $method, $path, $statusCode, $requestData)
    {
        // Enhanced logging for financial compliance
        $logData = [
            'tenant_id' => $tenantId,
            'method' => $method,
            'path' => $path,
            'status_code' => $statusCode,
            'timestamp' => date('c'),
            'industry' => 'financial'
        ];
        
        // Add financial-specific metrics
        if (isset($requestData['transaction_data']['amount'])) {
            $logData['transaction_amount'] = $requestData['transaction_data']['amount'];
        }
        
        if (isset($requestData['workflow_type'])) {
            $logData['workflow_type'] = $requestData['workflow_type'];
        }
        
        error_log("TrustAI Financial Usage: " . json_encode($logData));
    }
    
    /**
     * Log errors for debugging and compliance
     */
    private function logError(ContextInterface $context, $message)
    {
        error_log("TrustAI Financial Error: " . $message);
    }
}