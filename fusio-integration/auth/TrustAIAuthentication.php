<?php

/**
 * TrustAI Authentication Integration for Fusio
 * Handles API key validation and tenant authentication
 */

namespace App\Auth;

use Fusio\Engine\Authentication;
use Fusio\Engine\Context;
use Fusio\Engine\Request;
use PSX\Http\Exception\UnauthorizedException;

class TrustAIAuthentication implements Authentication
{
    /**
     * Validate the provided credentials and return a user object
     */
    public function validateCredentials(Request $request, Context $context)
    {
        try {
            // Extract API key from request
            $apiKey = $this->extractApiKey($request);
            
            if (!$apiKey) {
                throw new UnauthorizedException('No API key provided');
            }
            
            // Validate API key against TrustAI database
            $user = $this->validateApiKey($apiKey, $request, $context);
            
            if (!$user) {
                throw new UnauthorizedException('Invalid API key');
            }
            
            // Check if API key is expired
            if ($this->isExpired($user)) {
                throw new UnauthorizedException('API key has expired');
            }
            
            // Check rate limiting
            if (!$this->checkRateLimit($user, $request)) {
                throw new UnauthorizedException('Rate limit exceeded');
            }
            
            // Update last used timestamp
            $this->updateLastUsed($user['id']);
            
            return $user;
            
        } catch (UnauthorizedException $e) {
            // Log authentication failure
            error_log('TrustAI Auth Failure: ' . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Extract API key from request headers or query parameters
     */
    private function extractApiKey(Request $request)
    {
        $headers = $request->getHeaders();
        
        // Check Authorization header
        if (isset($headers['authorization']) || isset($headers['Authorization'])) {
            $auth = $headers['authorization'] ?? $headers['Authorization'];
            if (preg_match('/^Bearer\s+(.+)$/i', $auth, $matches)) {
                return $matches[1];
            }
        }
        
        // Check X-API-Key header
        if (isset($headers['x-api-key']) || isset($headers['X-API-Key'])) {
            return $headers['x-api-key'] ?? $headers['X-API-Key'];
        }
        
        // Check query parameter
        $uri = $request->getUri();
        $queryParams = $uri->getQueryParams();
        if (isset($queryParams['api_key'])) {
            return $queryParams['api_key'];
        }
        
        return null;
    }
    
    /**
     * Validate API key against TrustAI database
     */
    private function validateApiKey($apiKey, Request $request, Context $context)
    {
        try {
            // Connect to TrustAI database
            $pdo = $this->getTrustAIDatabase();
            
            // Hash the API key for comparison
            $hashedKey = hash('sha256', $apiKey);
            
            // Query for valid API key
            $stmt = $pdo->prepare("
                SELECT 
                    tak.id,
                    tak.tenant_id,
                    tak.key_name,
                    tak.permissions,
                    tak.rate_limit,
                    tak.quota,
                    tak.expires_at,
                    tak.is_active,
                    tt.tenant_name,
                    tt.industry_type,
                    tt.subscription_tier,
                    tt.status as tenant_status
                FROM trustai_api_keys tak
                JOIN trustai_tenants tt ON tak.tenant_id = tt.tenant_id
                WHERE tak.hashed_key = ? 
                AND tak.is_active = 1
                AND tt.status = 'active'
                LIMIT 1
            ");
            
            $stmt->execute([$hashedKey]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$user) {
                return null;
            }
            
            // Parse JSON fields
            if ($user['permissions']) {
                $user['permissions'] = json_decode($user['permissions'], true);
            }
            
            // Add user context for Fusio
            $user['app_id'] = $user['id'];
            $user['user_id'] = $user['tenant_id'];
            $user['name'] = $user['key_name'];
            $user['email'] = $user['tenant_id'] . '@trustai.com';
            
            return $user;
            
        } catch (\Exception $e) {
            error_log('TrustAI Database Error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Check if API key is expired
     */
    private function isExpired($user)
    {
        if (!$user['expires_at']) {
            return false; // No expiration set
        }
        
        $expiryDate = new \DateTime($user['expires_at']);
        $now = new \DateTime();
        
        return $now > $expiryDate;
    }
    
    /**
     * Check rate limiting for the API key
     */
    private function checkRateLimit($user, Request $request)
    {
        // In production, implement Redis-based rate limiting
        // For now, simple check based on quota
        if ($user['quota'] <= 0) {
            return false;
        }
        
        // Check current usage (simplified)
        // In production, implement proper usage tracking
        return true;
    }
    
    /**
     * Update last used timestamp
     */
    private function updateLastUsed($apiKeyId)
    {
        try {
            $pdo = $this->getTrustAIDatabase();
            $stmt = $pdo->prepare("
                UPDATE trustai_api_keys 
                SET last_used = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$apiKeyId]);
        } catch (\Exception $e) {
            error_log('Failed to update last used: ' . $e->getMessage());
        }
    }
    
    /**
     * Get TrustAI database connection
     */
    private function getTrustAIDatabase()
    {
        static $pdo = null;
        
        if ($pdo === null) {
            $databaseUrl = getenv('TRUSTAI_DATABASE_URL') ?: 'mysql:host=localhost;dbname=trustai_platform';
            $username = getenv('TRUSTAI_DB_USER') ?: 'trustai_user';
            $password = getenv('TRUSTAI_DB_PASSWORD') ?: 'trustai_password';
            
            $pdo = new \PDO($databaseUrl, $username, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        }
        
        return $pdo;
    }
    
    /**
     * Get scopes/permissions for the authenticated user
     */
    public function getScopes($user)
    {
        $scopes = ['default'];
        
        if (isset($user['permissions']) && is_array($user['permissions'])) {
            $scopes = array_merge($scopes, $user['permissions']);
        }
        
        // Add industry-specific scopes
        if (isset($user['industry_type'])) {
            $scopes[] = $user['industry_type'] . ':read';
            $scopes[] = $user['industry_type'] . ':write';
        }
        
        // Add subscription tier scopes
        if (isset($user['subscription_tier'])) {
            $tierScopes = $this->getTierScopes($user['subscription_tier']);
            $scopes = array_merge($scopes, $tierScopes);
        }
        
        return array_unique($scopes);
    }
    
    /**
     * Get scopes based on subscription tier
     */
    private function getTierScopes($tier)
    {
        $tierScopes = [
            'starter' => ['tenant:read', 'basic_api'],
            'professional' => ['tenant:read', 'tenant:write', 'advanced_api', 'webhooks'],
            'enterprise' => ['tenant:read', 'tenant:write', 'advanced_api', 'webhooks', 'custom_models'],
            'government' => ['tenant:read', 'tenant:write', 'advanced_api', 'webhooks', 'custom_models', 'security_clearance'],
            'custom' => ['tenant:read', 'tenant:write', 'advanced_api', 'webhooks', 'custom_models', 'security_clearance', 'unlimited']
        ];
        
        return $tierScopes[$tier] ?? $tierScopes['starter'];
    }
}

/**
 * TrustAI API Key Generator
 * Generates and manages API keys for TrustAI tenants
 */
class TrustAIApiKeyManager
{
    private $pdo;
    
    public function __construct()
    {
        $this->pdo = $this->getDatabaseConnection();
    }
    
    /**
     * Generate new API key for tenant
     */
    public function generateApiKey($tenantId, $name, $permissions = [], $expiresAt = null)
    {
        try {
            // Generate secure API key
            $apiKey = 'tk_' . bin2hex(random_bytes(32));
            $hashedKey = hash('sha256', $apiKey);
            
            // Insert into database
            $stmt = $this->pdo->prepare("
                INSERT INTO trustai_api_keys (
                    tenant_id, key_name, api_key, hashed_key, permissions, 
                    rate_limit, quota, expires_at, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $tenantId,
                $name,
                $apiKey,
                $hashedKey,
                json_encode($permissions),
                1000, // default rate limit
                10000, // default quota
                $expiresAt
            ]);
            
            $keyId = $this->pdo->lastInsertId();
            
            // Log API key creation
            error_log("TrustAI API Key Generated: Tenant=$tenantId, KeyID=$keyId");
            
            return [
                'id' => $keyId,
                'api_key' => $apiKey,
                'tenant_id' => $tenantId,
                'name' => $name,
                'permissions' => $permissions,
                'expires_at' => $expiresAt,
                'created_at' => date('c')
            ];
            
        } catch (\Exception $e) {
            error_log('Failed to generate API key: ' . $e->getMessage());
            throw new \Exception('Failed to generate API key');
        }
    }
    
    /**
     * Revoke API key
     */
    public function revokeApiKey($keyId, $tenantId)
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE trustai_api_keys 
                SET is_active = 0 
                WHERE id = ? AND tenant_id = ?
            ");
            
            $result = $stmt->execute([$keyId, $tenantId]);
            
            if ($stmt->rowCount() > 0) {
                error_log("TrustAI API Key Revoked: KeyID=$keyId, Tenant=$tenantId");
                return true;
            }
            
            return false;
            
        } catch (\Exception $e) {
            error_log('Failed to revoke API key: ' . $e->getMessage());
            throw new \Exception('Failed to revoke API key');
        }
    }
    
    /**
     * Get API key information (without revealing the key)
     */
    public function getApiKeyInfo($keyId, $tenantId)
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    id, tenant_id, key_name, permissions, rate_limit, quota,
                    usage_count, expires_at, created_at, last_used, is_active
                FROM trustai_api_keys
                WHERE id = ? AND tenant_id = ?
            ");
            
            $stmt->execute([$keyId, $tenantId]);
            $key = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($key && $key['permissions']) {
                $key['permissions'] = json_decode($key['permissions'], true);
            }
            
            return $key;
            
        } catch (\Exception $e) {
            error_log('Failed to get API key info: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * List API keys for tenant
     */
    public function listApiKeys($tenantId)
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    id, tenant_id, key_name, permissions, rate_limit, quota,
                    usage_count, expires_at, created_at, last_used, is_active,
                    CONCAT(SUBSTRING(api_key, 1, 8), '...', SUBSTRING(api_key, -4)) as masked_key
                FROM trustai_api_keys
                WHERE tenant_id = ?
                ORDER BY created_at DESC
            ");
            
            $stmt->execute([$tenantId]);
            $keys = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            // Parse JSON permissions
            foreach ($keys as &$key) {
                if ($key['permissions']) {
                    $key['permissions'] = json_decode($key['permissions'], true);
                }
            }
            
            return $keys;
            
        } catch (\Exception $e) {
            error_log('Failed to list API keys: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get database connection
     */
    private function getDatabaseConnection()
    {
        static $pdo = null;
        
        if ($pdo === null) {
            $databaseUrl = getenv('TRUSTAI_DATABASE_URL') ?: 'mysql:host=localhost;dbname=trustai_platform';
            $username = getenv('TRUSTAI_DB_USER') ?: 'trustai_user';
            $password = getenv('TRUSTAI_DB_PASSWORD') ?: 'trustai_password';
            
            $pdo = new \PDO($databaseUrl, $username, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        }
        
        return $pdo;
    }
}