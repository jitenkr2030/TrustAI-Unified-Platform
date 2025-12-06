<?php

namespace App\Action\TrustAI;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\ParametersInterface;
use Fusio\Engine\RequestInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Tenant Management Action for Fusio
 * Handles tenant creation, updates, and management
 */
class TenantAction extends ActionAbstract
{
    public function execute(RequestInterface $request, ParametersInterface $configuration, ContextInterface $context)
    {
        try {
            // Get TrustAI configuration
            $trustaiUrl = $configuration->get('trustai_url') ?: getenv('TRUSTAI_CONTROL_PLANE_URL');
            $apiKey = $this->getApiKey($context);
            
            // Extract tenant information
            $tenantId = $this->getTenantId($context);
            
            // Get request data
            $requestData = $request->getBody();
            $method = strtolower($request->getMethod());
            $path = $request->getUri()->getPath();
            
            // Route tenant operations
            if ($method === 'post' && $path === '/tenant/') {
                return $this->createTenant($trustaiUrl, $apiKey, $requestData, $context);
            } elseif ($method === 'get' && strpos($path, '/tenant/') === 0) {
                return $this->getTenant($trustaiUrl, $apiKey, $tenantId, $path, $context);
            } elseif ($method === 'put' && strpos($path, '/tenant/') === 0) {
                return $this->updateTenant($trustaiUrl, $apiKey, $tenantId, $requestData, $context);
            } elseif ($method === 'delete' && strpos($path, '/tenant/') === 0) {
                return $this->deleteTenant($trustaiUrl, $apiKey, $tenantId, $context);
            } else {
                return $this->response->json([
                    'success' => false,
                    'error' => 'Invalid tenant operation'
                ], 400);
            }
            
        } catch (RequestException $e) {
            $this->logError($context, 'Tenant API request failed: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Tenant service temporarily unavailable',
                'details' => $e->getResponse() ? json_decode($e->getResponse()->getBody(), true) : null
            ], $e->getResponse() ? $e->getResponse()->getStatusCode() : 500);
        } catch (\Exception $e) {
            $this->logError($context, 'Tenant action error: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Internal server error'
            ], 500);
        }
    }
    
    /**
     * Create new tenant
     */
    private function createTenant($trustaiUrl, $apiKey, $requestData, ContextInterface $context)
    {
        // Validate tenant creation request
        $validation = $this->validateTenantCreation($requestData);
        if (!$validation['valid']) {
            return $this->response->json([
                'success' => false,
                'error' => 'Invalid tenant data',
                'details' => $validation['errors']
            ], 400);
        }
        
        // Prepare tenant creation payload
        $tenantPayload = [
            'tenant_name' => $requestData['tenant_name'],
            'industry_type' => $requestData['industry_type'],
            'contact_email' => $requestData['contact_email'],
            'organization_size' => $requestData['organization_size'] ?? 'medium',
            'compliance_requirements' => $requestData['compliance_requirements'] ?? []
        ];
        
        // Add industry-specific configuration
        if (isset($requestData['industry_specific_config'])) {
            $tenantPayload['industry_specific_config'] = $requestData['industry_specific_config'];
        }
        
        // Make request to TrustAI Control Plane
        $client = new Client();
        $response = $client->post($trustaiUrl . '/api/v1/tenant/create', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ],
            'json' => $tenantPayload,
            'timeout' => 30
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        // Log tenant creation
        $this->logTenantOperation($context, 'create', $responseBody['tenant_id'], $requestData['industry_type']);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'create',
            'tenant' => $responseBody,
            'message' => 'Tenant created successfully'
        ], 201);
    }
    
    /**
     * Get tenant information
     */
    private function getTenant($trustaiUrl, $apiKey, $tenantId, $path, ContextInterface $context)
    {
        // Determine what tenant information to retrieve
        if (strpos($path, '/tenant/dashboard') !== false) {
            $endpoint = '/api/v1/tenant/dashboard';
        } elseif (strpos($path, '/tenant/usage') !== false) {
            $endpoint = '/api/v1/tenant/usage';
        } elseif (strpos($path, '/tenant/billing') !== false) {
            $endpoint = '/api/v1/tenant/billing';
        } else {
            $endpoint = '/api/v1/tenant/info';
        }
        
        // Make request to TrustAI Control Plane
        $client = new Client();
        $response = $client->get($trustaiUrl . $endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        // Log tenant access
        $this->logTenantOperation($context, 'read', $tenantId, 'dashboard');
        
        return $this->response->json([
            'success' => true,
            'operation' => 'read',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'timestamp' => date('c')
        ]);
    }
    
    /**
     * Update tenant information
     */
    private function updateTenant($trustaiUrl, $apiKey, $tenantId, $requestData, ContextInterface $context)
    {
        // Validate update request
        $validation = $this->validateTenantUpdate($requestData);
        if (!$validation['valid']) {
            return $this->response->json([
                'success' => false,
                'error' => 'Invalid update data',
                'details' => $validation['errors']
            ], 400);
        }
        
        // Make request to TrustAI Control Plane
        $client = new Client();
        $response = $client->put($trustaiUrl . '/api/v1/tenant/update', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'json' => $requestData,
            'timeout' => 30
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        // Log tenant update
        $this->logTenantOperation($context, 'update', $tenantId, 'configuration');
        
        return $this->response->json([
            'success' => true,
            'operation' => 'update',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'message' => 'Tenant updated successfully'
        ]);
    }
    
    /**
     * Delete tenant
     */
    private function deleteTenant($trustaiUrl, $apiKey, $tenantId, ContextInterface $context)
    {
        // Make request to TrustAI Control Plane
        $client = new Client();
        $response = $client->delete($trustaiUrl . '/api/v1/tenant/delete', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 30
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        // Log tenant deletion
        $this->logTenantOperation($context, 'delete', $tenantId, 'tenant_lifecycle');
        
        return $this->response->json([
            'success' => true,
            'operation' => 'delete',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'message' => 'Tenant deleted successfully'
        ]);
    }
    
    /**
     * Validate tenant creation request
     */
    private function validateTenantCreation($data)
    {
        $validation = ['valid' => true, 'errors' => []];
        
        // Required fields
        $required = ['tenant_name', 'industry_type', 'contact_email'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                $validation['valid'] = false;
                $validation['errors'][] = "Field '$field' is required";
            }
        }
        
        // Validate industry type
        $validIndustries = ['healthcare', 'financial', 'legal', 'government', 'research'];
        if (isset($data['industry_type']) && !in_array($data['industry_type'], $validIndustries)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid industry type";
        }
        
        // Validate email format
        if (isset($data['contact_email']) && !filter_var($data['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid email format";
        }
        
        return $validation;
    }
    
    /**
     * Validate tenant update request
     */
    private function validateTenantUpdate($data)
    {
        $validation = ['valid' => true, 'errors' => []];
        
        // Check if any valid fields are being updated
        $validFields = ['tenant_name', 'contact_email', 'organization_size', 'compliance_requirements'];
        $hasValidFields = false;
        
        foreach ($validFields as $field) {
            if (isset($data[$field])) {
                $hasValidFields = true;
                break;
            }
        }
        
        if (!$hasValidFields) {
            $validation['valid'] = false;
            $validation['errors'][] = "No valid fields provided for update";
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
     * Log tenant operations for audit trail
     */
    private function logTenantOperation(ContextInterface $context, $operation, $tenantId, $details)
    {
        error_log(sprintf(
            "TrustAI Tenant Operation: Operation=%s, Tenant=%s, Details=%s, Timestamp=%s",
            $operation, $tenantId, $details, date('c')
        ));
    }
    
    /**
     * Log errors for debugging
     */
    private function logError(ContextInterface $context, $message)
    {
        error_log("TrustAI Tenant Error: " . $message);
    }
}