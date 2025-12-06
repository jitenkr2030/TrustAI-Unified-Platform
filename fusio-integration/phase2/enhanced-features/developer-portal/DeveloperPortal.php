<?php
/**
 * TrustAI Developer Portal Implementation
 * Enables third-party integrations and developer onboarding
 */

namespace TrustAI\Portal;

use Fusio\Engine\ActionAbstract;
use Fusio\Engine\ContextInterface;
use Fusio\Engine\RequestInterface;
use Fusio\Engine\ResponseInterface;
use Fusio\Engine\ActionInterface;

class DeveloperPortal extends ActionAbstract implements ActionInterface
{
    private $db;
    private $portalConfig;
    
    public function execute(RequestInterface $request, ContextInterface $context, ResponseInterface $response)
    {
        $this->db = $context->getConnector()->getConnection();
        $this->portalConfig = $this->loadPortalConfig();
        
        $action = $request->getUri()->getPath();
        
        switch (true) {
            case preg_match('#^/portal/developer/onboard$#', $action):
                return $this->handleOnboarding($request, $response);
            case preg_match('#^/portal/developer/apps$#', $action):
                return $this->handleAppManagement($request, $response);
            case preg_match('#^/portal/developer/keys$#', $action):
                return $this->handleKeyManagement($request, $response);
            case preg_match('#^/portal/developer/analytics$#', $action):
                return $this->handleDeveloperAnalytics($request, $response);
            case preg_match('#^/portal/developer/webhooks$#', $action):
                return $this->handleWebhookManagement($request, $response);
            case preg_match('#^/portal/developer/docs$#', $action):
                return $this->handleDocumentation($request, $response);
            case preg_match('#^/portal/developer/support$#', $action):
                return $this->handleSupport($request, $response);
            default:
                return $this->handleDashboard($request, $response);
        }
    }
    
    private function handleOnboarding(RequestInterface $request, ResponseInterface $response)
    {
        $method = $request->getMethod();
        
        if ($method === 'GET') {
            // Show onboarding form
            $onboardingData = [
                'steps' => [
                    [
                        'id' => 1,
                        'title' => 'Account Setup',
                        'description' => 'Create your developer account',
                        'required' => true,
                        'completed' => false
                    ],
                    [
                        'id' => 2,
                        'title' => 'API Access',
                        'description' => 'Generate your first API key',
                        'required' => true,
                        'completed' => false
                    ],
                    [
                        'id' => 3,
                        'title' => 'First Integration',
                        'description' => 'Make your first API call',
                        'required' => true,
                        'completed' => false
                    ],
                    [
                        'id' => 4,
                        'title' => 'Production Setup',
                        'description' => 'Configure production environment',
                        'required' => false,
                        'completed' => false
                    ]
                ],
                'resources' => [
                    'documentation' => '/portal/docs',
                    'code_samples' => '/portal/samples',
                    'community' => '/portal/community',
                    'support' => '/portal/support'
                ],
                'api_plans' => $this->getAPISubscriptionPlans()
            ];
            
            return $response->build(200, [], $onboardingData);
        }
        
        if ($method === 'POST') {
            // Process onboarding form
            $data = json_decode($request->getBody(), true);
            
            $developer = [
                'developer_id' => $this->generateDeveloperId(),
                'email' => $data['email'],
                'name' => $data['name'],
                'company' => $data['company'] ?? null,
                'use_case' => $data['use_case'],
                'industry' => $data['industry'],
                'api_plan' => $data['api_plan'] ?? 'FREE',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'onboarding_completed' => false
            ];
            
            // Save developer profile
            $this->saveDeveloperProfile($developer);
            
            // Generate initial API key
            $apiKey = $this->generateAPIKey($developer['developer_id']);
            
            // Send welcome email
            $this->sendWelcomeEmail($developer, $apiKey);
            
            // Log onboarding event
            $this->logEvent('developer_onboarded', $developer['developer_id']);
            
            return $response->build(201, [], [
                'developer_id' => $developer['developer_id'],
                'api_key' => $apiKey,
                'onboarding_url' => '/portal/developer/onboard',
                'dashboard_url' => '/portal/developer/dashboard'
            ]);
        }
        
        return $response->build(405, [], ['error' => 'Method not allowed']);
    }
    
    private function handleAppManagement(RequestInterface $request, ResponseInterface $response)
    {
        $method = $request->getMethod();
        $developerId = $this->getDeveloperId($request);
        
        if (!$developerId) {
            return $response->build(401, [], ['error' => 'Authentication required']);
        }
        
        if ($method === 'GET') {
            // List developer's applications
            $apps = $this->getDeveloperApps($developerId);
            
            return $response->build(200, [], [
                'applications' => $apps,
                'total' => count($apps),
                'limits' => $this->getAppLimits($developerId)
            ]);
        }
        
        if ($method === 'POST') {
            // Create new application
            $data = json_decode($request->getBody(), true);
            
            $app = [
                'app_id' => $this->generateAppId(),
                'developer_id' => $developerId,
                'name' => $data['name'],
                'description' => $data['description'],
                'category' => $data['category'],
                'website' => $data['website'] ?? null,
                'callback_url' => $data['callback_url'] ?? null,
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'api_keys' => []
            ];
            
            // Validate app limits
            $limits = $this->getAppLimits($developerId);
            if ($limits['current_apps'] >= $limits['max_apps']) {
                return $response->build(403, [], ['error' => 'Application limit reached']);
            }
            
            // Save application
            $this->saveApplication($app);
            
            // Generate API keys for the application
            $primaryKey = $this->generateAppAPIKey($app['app_id'], 'primary');
            $secondaryKey = $this->generateAppAPIKey($app['app_id'], 'secondary');
            
            $app['api_keys'] = [
                'primary' => $primaryKey,
                'secondary' => $secondaryKey
            ];
            
            // Log event
            $this->logEvent('application_created', $developerId, $app['app_id']);
            
            return $response->build(201, [], $app);
        }
        
        return $response->build(405, [], ['error' => 'Method not allowed']);
    }
    
    private function handleKeyManagement(RequestInterface $request, ResponseInterface $response)
    {
        $method = $request->getMethod();
        $developerId = $this->getDeveloperId($request);
        
        if (!$developerId) {
            return $response->build(401, [], ['error' => 'Authentication required']);
        }
        
        if ($method === 'GET') {
            // List API keys
            $keys = $this->getDeveloperAPIKeys($developerId);
            
            return $response->build(200, [], ['api_keys' => $keys]);
        }
        
        if ($method === 'POST') {
            // Generate new API key
            $data = json_decode($request->getBody(), true);
            
            $keyType = $data['type'] ?? 'standard';
            $permissions = $data['permissions'] ?? ['read'];
            
            $apiKey = $this->generateAPIKeyWithPermissions($developerId, $keyType, $permissions);
            
            // Log event
            $this->logEvent('api_key_created', $developerId);
            
            return $response->build(201, [], ['api_key' => $apiKey]);
        }
        
        if ($method === 'DELETE') {
            // Revoke API key
            $keyId = $request->getUri()->getQueryParam('key_id');
            
            if (!$keyId) {
                return $response->build(400, [], ['error' => 'Key ID required']);
            }
            
            $this->revokeAPIKey($keyId, $developerId);
            
            // Log event
            $this->logEvent('api_key_revoked', $developerId);
            
            return $response->build(204, [], null);
        }
        
        return $response->build(405, [], ['error' => 'Method not allowed']);
    }
    
    private function handleDeveloperAnalytics(RequestInterface $request, ResponseInterface $response)
    {
        $developerId = $this->getDeveloperId($request);
        
        if (!$developerId) {
            return $response->build(401, [], ['error' => 'Authentication required']);
        }
        
        $period = $request->getUri()->getQueryParam('period') ?? '30d';
        
        $analytics = [
            'developer_id' => $developerId,
            'period' => $period,
            'usage' => [
                'api_calls' => $this->getAPICallStats($developerId, $period),
                'response_times' => $this->getResponseTimeStats($developerId, $period),
                'error_rates' => $this->getErrorRateStats($developerId, $period),
                'popular_endpoints' => $this->getPopularEndpoints($developerId, $period)
            ],
            'billing' => [
                'current_plan' => $this->getCurrentPlan($developerId),
                'usage_this_period' => $this->getUsageThisPeriod($developerId),
                'projected_cost' => $this->getProjectedCost($developerId),
                'billing_history' => $this->getBillingHistory($developerId)
            ],
            'engagement' => [
                'login_frequency' => $this->getLoginFrequency($developerId),
                'feature_usage' => $this->getFeatureUsage($developerId),
                'support_tickets' => $this->getSupportTickets($developerId)
            ]
        ];
        
        return $response->build(200, [], $analytics);
    }
    
    private function handleWebhookManagement(RequestInterface $request, ResponseInterface $response)
    {
        $method = $request->getMethod();
        $developerId = $this->getDeveloperId($request);
        
        if (!$developerId) {
            return $response->build(401, [], ['error' => 'Authentication required']);
        }
        
        if ($method === 'GET') {
            // List webhooks
            $webhooks = $this->getDeveloperWebhooks($developerId);
            
            return $response->build(200, [], ['webhooks' => $webhooks]);
        }
        
        if ($method === 'POST') {
            // Create webhook
            $data = json_decode($request->getBody(), true);
            
            $webhook = [
                'webhook_id' => $this->generateWebhookId(),
                'developer_id' => $developerId,
                'url' => $data['url'],
                'events' => $data['events'],
                'secret' => $this->generateWebhookSecret(),
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            // Test webhook
            $testResult = $this->testWebhook($webhook['url']);
            
            if (!$testResult['success']) {
                return $response->build(400, [], [
                    'error' => 'Webhook test failed',
                    'details' => $testResult['error']
                ]);
            }
            
            // Save webhook
            $this->saveWebhook($webhook);
            
            return $response->build(201, [], $webhook);
        }
        
        return $response->build(405, [], ['error' => 'Method not allowed']);
    }
    
    private function handleDocumentation(RequestInterface $request, ResponseInterface $response)
    {
        $docType = $request->getUri()->getQueryParam('type') ?? 'api';
        
        $documentation = [
            'api' => [
                'openapi_spec' => '/portal/docs/openapi.json',
                'quick_start' => '/portal/docs/quick-start',
                'authentication' => '/portal/docs/authentication',
                'rate_limiting' => '/portal/docs/rate-limiting',
                'error_handling' => '/portal/docs/errors',
                'webhooks' => '/portal/docs/webhooks',
                'sdks' => [
                    'python' => '/portal/docs/sdk/python',
                    'javascript' => '/portal/docs/sdk/javascript',
                    'java' => '/portal/docs/sdk/java',
                    'go' => '/portal/docs/sdk/go'
                ]
            ],
            'guides' => [
                'getting_started' => '/portal/guides/getting-started',
                'integration_tutorials' => '/portal/guides/integrations',
                'best_practices' => '/portal/guides/best-practices',
                'security' => '/portal/guides/security',
                'troubleshooting' => '/portal/guides/troubleshooting'
            ],
            'resources' => [
                'code_samples' => '/portal/resources/samples',
                'postman_collection' => '/portal/resources/postman.json',
                'openapi_spec' => '/portal/resources/openapi.yaml',
                'changelog' => '/portal/resources/changelog'
            ]
        ];
        
        return $response->build(200, [], $documentation);
    }
    
    private function handleSupport(RequestInterface $request, ResponseInterface $response)
    {
        $supportChannels = [
            'documentation' => '/portal/support/docs',
            'community_forum' => '/portal/support/community',
            'email_support' => 'support@trustai.com',
            'status_page' => '/portal/support/status',
            'contact_form' => '/portal/support/contact'
        ];
        
        $supportResources = [
            'faq' => '/portal/support/faq',
            'troubleshooting' => '/portal/support/troubleshooting',
            'api_status' => '/portal/support/status',
            'service_health' => '/portal/support/health'
        ];
        
        return $response->build(200, [], [
            'channels' => $supportChannels,
            'resources' => $supportResources,
            'sla' => $this->getSLADetails()
        ]);
    }
    
    private function handleDashboard(RequestInterface $request, ResponseInterface $response)
    {
        $developerId = $this->getDeveloperId($request);
        
        if (!$developerId) {
            return $response->build(401, [], ['error' => 'Authentication required']);
        }
        
        $dashboard = [
            'developer' => $this->getDeveloperProfile($developerId),
            'quick_stats' => [
                'api_calls_today' => $this->getAPICallsToday($developerId),
                'active_apps' => $this->getActiveAppCount($developerId),
                'api_keys' => $this->getAPIKeyCount($developerId),
                'webhooks' => $this->getWebhookCount($developerId)
            ],
            'recent_activity' => $this->getRecentActivity($developerId),
            'alerts' => $this->getDeveloperAlerts($developerId),
            'next_steps' => $this->getNextSteps($developerId)
        ];
        
        return $response->build(200, [], $dashboard);
    }
    
    private function loadPortalConfig(): array
    {
        return [
            'onboarding' => [
                'require_email_verification' => true,
                'require_company_info' => false,
                'auto_generate_keys' => true
            ],
            'limits' => [
                'free_tier' => [
                    'apps' => 3,
                    'keys' => 5,
                    'webhooks' => 2,
                    'api_calls_per_month' => 10000
                ],
                'paid_tiers' => [
                    'unlimited' => true
                ]
            ],
            'features' => [
                'webhooks' => true,
                'analytics' => true,
                'api_keys' => true,
                'app_management' => true
            ]
        ];
    }
    
    private function generateDeveloperId(): string
    {
        return 'dev_' . uniqid();
    }
    
    private function generateAppId(): string
    {
        return 'app_' . uniqid();
    }
    
    private function generateAPIKey(string $developerId): string
    {
        return $developerId . '_' . bin2hex(random_bytes(16));
    }
    
    private function generateAppAPIKey(string $appId, string $type): string
    {
        return $appId . '_' . $type . '_' . bin2hex(random_bytes(16));
    }
    
    private function generateAPIKeyWithPermissions(string $developerId, string $type, array $permissions): array
    {
        $keyId = 'key_' . uniqid();
        $apiKey = $developerId . '_' . $type . '_' . bin2hex(random_bytes(16));
        
        return [
            'key_id' => $keyId,
            'api_key' => $apiKey,
            'type' => $type,
            'permissions' => $permissions,
            'created_at' => date('Y-m-d H:i:s')
        ];
    }
    
    private function generateWebhookId(): string
    {
        return 'wh_' . uniqid();
    }
    
    private function generateWebhookSecret(): string
    {
        return bin2hex(random_bytes(32));
    }
    
    private function getDeveloperId(RequestInterface $request): ?string
    {
        // Extract developer ID from API key or JWT token
        $apiKey = $request->getHeader('X-API-Key');
        if ($apiKey) {
            return $this->extractDeveloperIdFromKey($apiKey);
        }
        
        // Check authorization header
        $auth = $request->getHeader('Authorization');
        if ($auth && strpos($auth, 'Bearer ') === 0) {
            $token = substr($auth, 7);
            return $this->extractDeveloperIdFromToken($token);
        }
        
        return null;
    }
    
    private function extractDeveloperIdFromKey(string $apiKey): ?string
    {
        $parts = explode('_', $apiKey);
        return $parts[0] ?? null;
    }
    
    private function extractDeveloperIdFromToken(string $token): ?string
    {
        // Simple implementation - in production, validate JWT
        return 'dev_' . base64_decode($token);
    }
    
    private function getAPISubscriptionPlans(): array
    {
        return [
            [
                'id' => 'free',
                'name' => 'Free',
                'price' => 0,
                'api_calls' => 10000,
                'apps' => 3,
                'support' => 'community'
            ],
            [
                'id' => 'pro',
                'name' => 'Professional',
                'price' => 99,
                'api_calls' => 100000,
                'apps' => 10,
                'support' => 'email'
            ],
            [
                'id' => 'enterprise',
                'name' => 'Enterprise',
                'price' => 999,
                'api_calls' => 'unlimited',
                'apps' => 'unlimited',
                'support' => 'dedicated'
            ]
        ];
    }
    
    private function saveDeveloperProfile(array $developer): void
    {
        // Implementation would save to database
        // For demo, just log the operation
        error_log("Saving developer profile: " . json_encode($developer));
    }
    
    private function sendWelcomeEmail(array $developer, string $apiKey): void
    {
        // Implementation would send email via SMTP
        // For demo, just log the operation
        error_log("Sending welcome email to: " . $developer['email']);
    }
    
    private function logEvent(string $event, string $developerId, string $appId = null): void
    {
        // Implementation would log to analytics database
        error_log("Event: $event, Developer: $developerId" . ($appId ? ", App: $appId" : ""));
    }
    
    private function getDeveloperApps(string $developerId): array
    {
        // Mock implementation
        return [
            [
                'app_id' => 'app_demo_1',
                'name' => 'Demo Application',
                'description' => 'Sample application for testing',
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s', strtotime('-7 days'))
            ]
        ];
    }
    
    private function getAppLimits(string $developerId): array
    {
        return [
            'max_apps' => 3,
            'current_apps' => 1
        ];
    }
    
    private function saveApplication(array $app): void
    {
        error_log("Saving application: " . json_encode($app));
    }
    
    private function getDeveloperAPIKeys(string $developerId): array
    {
        return [
            [
                'key_id' => 'key_demo_1',
                'type' => 'primary',
                'permissions' => ['read', 'write'],
                'created_at' => date('Y-m-d H:i:s', strtotime('-7 days')),
                'last_used' => date('Y-m-d H:i:s')
            ]
        ];
    }
    
    private function revokeAPIKey(string $keyId, string $developerId): void
    {
        error_log("Revoking API key: $keyId for developer: $developerId");
    }
    
    private function getDeveloperWebhooks(string $developerId): array
    {
        return [];
    }
    
    private function testWebhook(string $url): array
    {
        // Mock implementation
        return [
            'success' => true,
            'response_time' => 150
        ];
    }
    
    private function saveWebhook(array $webhook): void
    {
        error_log("Saving webhook: " . json_encode($webhook));
    }
    
    private function getAPICallStats(string $developerId, string $period): array
    {
        return [
            'total' => 1250,
            'success' => 1200,
            'errors' => 50,
            'rate_limited' => 10
        ];
    }
    
    private function getResponseTimeStats(string $developerId, string $period): array
    {
        return [
            'average' => 245,
            'p95' => 500,
            'p99' => 800
        ];
    }
    
    private function getErrorRateStats(string $developerId, string $period): array
    {
        return [
            'rate' => 4.0,
            'breakdown' => [
                '4xx' => 3.5,
                '5xx' => 0.5
            ]
        ];
    }
    
    private function getPopularEndpoints(string $developerId, string $period): array
    {
        return [
            '/api/v1/analytics/dashboard' => 450,
            '/api/v1/healthcare/patients' => 320,
            '/api/v1/financial/transactions' => 280
        ];
    }
    
    private function getCurrentPlan(string $developerId): array
    {
        return [
            'id' => 'free',
            'name' => 'Free',
            'api_calls_used' => 1250,
            'api_calls_limit' => 10000
        ];
    }
    
    private function getUsageThisPeriod(string $developerId): array
    {
        return [
            'api_calls' => 1250,
            'storage_mb' => 50,
            'bandwidth_mb' => 250
        ];
    }
    
    private function getProjectedCost(string $developerId): float
    {
        return 0.0; // Free tier
    }
    
    private function getBillingHistory(string $developerId): array
    {
        return [];
    }
    
    private function getLoginFrequency(string $developerId): array
    {
        return [
            'last_30_days' => 15,
            'average_per_week' => 3
        ];
    }
    
    private function getFeatureUsage(string $developerId): array
    {
        return [
            'api_calls' => 'high',
            'analytics' => 'medium',
            'webhooks' => 'low'
        ];
    }
    
    private function getSupportTickets(string $developerId): array
    {
        return [
            'open' => 0,
            'closed' => 2,
            'response_time' => '4 hours'
        ];
    }
    
    private function getSLADetails(): array
    {
        return [
            'uptime' => '99.9%',
            'response_time' => '< 2 hours',
            'resolution_time' => '< 24 hours'
        ];
    }
    
    private function getDeveloperProfile(string $developerId): array
    {
        return [
            'developer_id' => $developerId,
            'name' => 'Demo Developer',
            'email' => 'demo@company.com',
            'company' => 'Demo Company',
            'plan' => 'Free',
            'member_since' => date('Y-m-d', strtotime('-30 days'))
        ];
    }
    
    private function getAPICallsToday(string $developerId): int
    {
        return 150;
    }
    
    private function getActiveAppCount(string $developerId): int
    {
        return 1;
    }
    
    private function getAPIKeyCount(string $developerId): int
    {
        return 2;
    }
    
    private function getWebhookCount(string $developerId): int
    {
        return 0;
    }
    
    private function getRecentActivity(string $developerId): array
    {
        return [
            [
                'type' => 'api_call',
                'description' => 'Made API call to /analytics/dashboard',
                'timestamp' => date('Y-m-d H:i:s', strtotime('-1 hour'))
            ],
            [
                'type' => 'app_created',
                'description' => 'Created Demo Application',
                'timestamp' => date('Y-m-d H:i:s', strtotime('-1 day'))
            ]
        ];
    }
    
    private function getDeveloperAlerts(string $developerId): array
    {
        return [
            [
                'type' => 'info',
                'message' => 'Welcome to TrustAI Developer Portal',
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }
    
    private function getNextSteps(string $developerId): array
    {
        return [
            'Complete your first API call',
            'Set up webhooks for real-time notifications',
            'Explore our SDKs and code samples'
        ];
    }
}