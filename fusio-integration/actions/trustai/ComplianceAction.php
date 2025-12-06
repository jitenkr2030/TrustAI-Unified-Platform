<?php

namespace App\Action\TrustAI;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\ParametersInterface;
use Fusio\Engine\RequestInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Compliance Action for Fusio
 * Handles compliance assessments and framework validation
 */
class ComplianceAction extends ActionAbstract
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
            
            // Route compliance operations
            if ($method === 'get' && $path === '/compliance/') {
                return $this->getComplianceStatus($trustaiUrl, $apiKey, $tenantId, $context);
            } elseif ($method === 'post' && strpos($path, '/compliance/assess') !== false) {
                return $this->assessCompliance($trustaiUrl, $apiKey, $tenantId, $requestData, $context);
            } elseif ($method === 'get' && strpos($path, '/compliance/frameworks') !== false) {
                return $this->getComplianceFrameworks($trustaiUrl, $apiKey, $tenantId, $context);
            } elseif ($method === 'get' && strpos($path, '/compliance/audit') !== false) {
                return $this->getComplianceAudit($trustaiUrl, $apiKey, $tenantId, $context);
            } elseif ($method === 'post' && strpos($path, '/compliance/validate') !== false) {
                return $this->validateCompliance($trustaiUrl, $apiKey, $tenantId, $requestData, $context);
            } else {
                return $this->response->json([
                    'success' => false,
                    'error' => 'Invalid compliance operation'
                ], 400);
            }
            
        } catch (RequestException $e) {
            $this->logError($context, 'Compliance API request failed: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Compliance service temporarily unavailable',
                'details' => $e->getResponse() ? json_decode($e->getResponse()->getBody(), true) : null
            ], $e->getResponse() ? $e->getResponse()->getStatusCode() : 500);
        } catch (\Exception $e) {
            $this->logError($context, 'Compliance action error: ' . $e->getMessage());
            
            return $this->response->json([
                'success' => false,
                'error' => 'Internal server error'
            ], 500);
        }
    }
    
    /**
     * Get current compliance status for tenant
     */
    private function getComplianceStatus($trustaiUrl, $apiKey, $tenantId, ContextInterface $context)
    {
        $client = new Client();
        $response = $client->get($trustaiUrl . '/api/v1/compliance/status', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logComplianceOperation($context, 'get_compliance_status', $tenantId);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'get_compliance_status',
            'data' => $responseBody,
            'tenant_id' => $tenantId
        ]);
    }
    
    /**
     * Perform compliance assessment
     */
    private function assessCompliance($trustaiUrl, $apiKey, $tenantId, $requestData, ContextInterface $context)
    {
        // Validate compliance assessment request
        $validation = $this->validateComplianceAssessment($requestData);
        if (!$validation['valid']) {
            return $this->response->json([
                'success' => false,
                'error' => 'Invalid compliance assessment request',
                'details' => $validation['errors']
            ], 400);
        }
        
        $client = new Client();
        $response = $client->post($trustaiUrl . '/api/v1/compliance/assess', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'json' => $requestData,
            'timeout' => 60 // Longer timeout for compliance assessment
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logComplianceOperation($context, 'assess_compliance', $tenantId, $requestData);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'assess_compliance',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'assessment_id' => $responseBody['assessment_id'] ?? null
        ]);
    }
    
    /**
     * Get available compliance frameworks
     */
    private function getComplianceFrameworks($trustaiUrl, $apiKey, $tenantId, ContextInterface $context)
    {
        $client = new Client();
        $response = $client->get($trustaiUrl . '/api/v1/compliance/frameworks', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logComplianceOperation($context, 'get_compliance_frameworks', $tenantId);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'get_compliance_frameworks',
            'data' => $responseBody,
            'tenant_id' => $tenantId
        ]);
    }
    
    /**
     * Get compliance audit trail
     */
    private function getComplianceAudit($trustaiUrl, $apiKey, $tenantId, ContextInterface $context)
    {
        $client = new Client();
        $response = $client->get($trustaiUrl . '/api/v1/compliance/audit', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 15
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logComplianceOperation($context, 'get_compliance_audit', $tenantId);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'get_compliance_audit',
            'data' => $responseBody,
            'tenant_id' => $tenantId
        ]);
    }
    
    /**
     * Validate compliance for specific operation
     */
    private function validateCompliance($trustaiUrl, $apiKey, $tenantId, $requestData, ContextInterface $context)
    {
        // Validate compliance validation request
        $validation = $this->validateComplianceValidation($requestData);
        if (!$validation['valid']) {
            return $this->response->json([
                'success' => false,
                'error' => 'Invalid compliance validation request',
                'details' => $validation['errors']
            ], 400);
        }
        
        $client = new Client();
        $response = $client->post($trustaiUrl . '/api/v1/compliance/validate', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'X-Tenant-ID' => $tenantId,
                'Content-Type' => 'application/json'
            ],
            'json' => $requestData,
            'timeout' => 30
        ]);
        
        $responseBody = json_decode($response->getBody(), true);
        
        $this->logComplianceOperation($context, 'validate_compliance', $tenantId, $requestData);
        
        return $this->response->json([
            'success' => true,
            'operation' => 'validate_compliance',
            'data' => $responseBody,
            'tenant_id' => $tenantId,
            'validation_result' => $responseBody['validation_result'] ?? null
        ]);
    }
    
    /**
     * Validate compliance assessment request
     */
    private function validateComplianceAssessment($data)
    {
        $validation = ['valid' => true, 'errors' => []];
        
        // Required fields
        if (!isset($data['framework'])) {
            $validation['valid'] = false;
            $validation['errors'][] = "Compliance framework is required";
        }
        
        // Validate framework
        $validFrameworks = ['HIPAA', 'GDPR', 'SOC2', 'PCI_DSS', 'FINRA', 'FedRAMP', 'ResearchEthics'];
        if (isset($data['framework']) && !in_array($data['framework'], $validFrameworks)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid compliance framework";
        }
        
        // Validate assessment type
        if (isset($data['assessment_type'])) {
            $validTypes = ['full', 'partial', 'specific_controls', 'gap_analysis'];
            if (!in_array($data['assessment_type'], $validTypes)) {
                $validation['valid'] = false;
                $validation['errors'][] = "Invalid assessment type";
            }
        }
        
        return $validation;
    }
    
    /**
     * Validate compliance validation request
     */
    private function validateComplianceValidation($data)
    {
        $validation = ['valid' => true, 'errors' => []];
        
        // Required fields
        if (!isset($data['operation_type'])) {
            $validation['valid'] = false;
            $validation['errors'][] = "Operation type is required";
        }
        
        if (!isset($data['data_being_processed'])) {
            $validation['valid'] = false;
            $validation['errors'][] = "Data being processed must be specified";
        }
        
        // Validate operation type
        $validOperations = ['data_processing', 'data_storage', 'data_transfer', 'user_access', 'system_access'];
        if (isset($data['operation_type']) && !in_array($data['operation_type'], $validOperations)) {
            $validation['valid'] = false;
            $validation['errors'][] = "Invalid operation type";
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
     * Log compliance operations for audit trail
     */
    private function logComplianceOperation(ContextInterface $context, $operation, $tenantId, $details = null)
    {
        $logData = [
            'operation' => $operation,
            'tenant_id' => $tenantId,
            'timestamp' => date('c'),
            'type' => 'compliance',
            'audit_level' => 'high'
        ];
        
        if ($details) {
            // Sanitize details for logging (remove sensitive data)
            $sanitizedDetails = $this->sanitizeComplianceDetails($details);
            $logData['details'] = $sanitizedDetails;
        }
        
        error_log("TrustAI Compliance Operation: " . json_encode($logData));
    }
    
    /**
     * Sanitize compliance details for logging
     */
    private function sanitizeComplianceDetails($details)
    {
        // Remove or mask sensitive information
        $sanitized = $details;
        
        // Remove actual data content, keep structure
        if (isset($sanitized['data_being_processed'])) {
            $sanitized['data_being_processed'] = 'data_present';
        }
        
        if (isset($sanitized['sensitive_fields'])) {
            $sanitized['sensitive_fields'] = count($sanitized['sensitive_fields']) . ' fields';
        }
        
        return $sanitized;
    }
    
    /**
     * Log errors for debugging
     */
    private function logError(ContextInterface $context, $message)
    {
        error_log("TrustAI Compliance Error: " . $message);
    }
}