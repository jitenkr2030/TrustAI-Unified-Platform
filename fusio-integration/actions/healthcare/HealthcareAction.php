<?php

namespace App\Action\TrustAI;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\ParametersInterface;
use Fusio\Engine\RequestInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Healthcare Module Action for Fusio
 * Handles healthcare-specific API requests
 */
class HealthcareAction extends ActionAbstract
{
    public function execute(RequestInterface $request, ParametersInterface $configuration, ContextInterface $context)
    {
        try {
            // Get TrustAI configuration
            $trustaiUrl = $configuration->get('trustai_url') ?: getenv('HEALTHCARE_MODULE_URL');
            $apiKey = $this->getApiKey($context);
            
            // Extract tenant information
            $tenantId = $this->getTenantId($context);
            
            // Get request data
            $requestData = $request->getBody();
            $method = strtolower($request->getMethod());
            $path = $request->getUri()->getPath();
            
            // Build healthcare-specific endpoint
            $endpoint = $this->buildHealthcareEndpoint($method, $path, $requestData);
            
            // Make request to TrustAI Healthcare Module
            $client = new Client();
            $response = $client->post($trustaiUrl . $endpoint, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'X-Tenant-ID' => $tenantId,
                    'Content-Type' => 'application/json',
                    'X-Industry' => 'healthcare'
                ],
                'json' => $requestData,
                'timeout' => 30
            ]);
            
            $responseBody = json_decode($response->getBody(), true);
            
            // Log usage for analytics
            $this->logUsage($context, $tenantId, 'healthcare', $method, $path, $response->getStatusCode());
            
            // Return standardized response
            return $this->response->json([
                'success' => true,
                'industry' => 'healthcare',
                'data' => $responseBody,
                'tenant_id' => $tenantId,
                'timestamp' => date('c')
            ], $response->getStatusCode());
            
        } catch (RequestException $e) {
            $this->logError($context, 'Healthcare API request failed: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Healthcare service temporarily unavailable',
                'details' => $e->getResponse() ? json_decode($e->getResponse()->getBody(), true) : null
            ], $e->getResponse() ? $e->getResponse()->getStatusCode() : 500);
        } catch (\Exception $e) {
            $this->logError($context, 'Healthcare action error: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Internal server error'
            ], 500);
        }
    }
    
    /**
     * Build healthcare-specific endpoint based on request
     */
    private function buildHealthcareEndpoint($method, $path, $data)
    {
        // Map common healthcare workflows
        $endpointMappings = [
            'GET /healthcare/' => '/api/v1/healthcapabilities',
            'POST /healthcare/' => '/api/v1/healthprocess',
            'GET /healthcare/imaging' => '/api/v1/healthcare/imaging',
            'POST /healthcare/imaging' => '/api/v1/healthcare/imaging/analyze',
            'POST /healthcare/patient' => '/api/v1/healthcare/patient/analyze',
            'POST /healthcare/compliance' => '/api/v1/healthcare/compliance/hipaa',
            'GET /healthcare/audit' => '/api/v1/healthcare/audit/logs'
        ];
        
        $key = $method . ' ' . $path;
        
        if (isset($endpointMappings[$key])) {
            return $endpointMappings[$key];
        }
        
        // Default healthcare endpoint
        return '/api/v1/healthcare' . $path;
    }
    
    /**
     * Get API key from request or context
     */
    private function getApiKey(ContextInterface $context)
    {
        // Check for API key in request headers
        $request = $context->getRequest();
        $apiKey = $request->getHeader('Authorization');
        
        if (strpos($apiKey, 'Bearer ') === 0) {
            return substr($apiKey, 7);
        }
        
        // Fallback to configuration
        return getenv('TRUSTAI_API_KEY') ?: 'default_trustai_key';
    }
    
    /**
     * Get tenant ID from request or context
     */
    private function getTenantId(ContextInterface $context)
    {
        $request = $context->getRequest();
        
        // Check for tenant ID in headers
        $tenantId = $request->getHeader('X-Tenant-ID');
        if ($tenantId) {
            return $tenantId;
        }
        
        // Check for tenant ID in query parameters
        $queryParams = $request->getUri()->getQueryParams();
        if (isset($queryParams['tenant_id'])) {
            return $queryParams['tenant_id'];
        }
        
        // Default tenant for testing
        return 'default_tenant';
    }
    
    /**
     * Log usage for analytics and billing
     */
    private function logUsage(ContextInterface $context, $tenantId, $industry, $method, $path, $statusCode)
    {
        // In production, this would log to trustai_usage table
        error_log(sprintf(
            "TrustAI Usage: Tenant=%s, Industry=%s, Method=%s, Path=%s, Status=%d",
            $tenantId, $industry, $method, $path, $statusCode
        ));
    }
    
    /**
     * Log errors for debugging and monitoring
     */
    private function logError(ContextInterface $context, $message)
    {
        error_log("TrustAI Healthcare Error: " . $message);
    }
}