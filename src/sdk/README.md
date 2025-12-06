# TrustAI Multi-Language SDK Documentation

## Overview

TrustAI provides comprehensive SDK support for multiple programming languages, enabling developers to integrate TrustAI's multi-industry AI capabilities into their applications using their preferred technology stack.

## Supported Languages

### 1. Python SDK
- **Location**: `src/sdk/python/`
- **Installation**: `pip install trustai-sdk`
- **Use Cases**: Data science, machine learning, research, web applications
- **Dependencies**: asyncio, aiohttp, pydantic

### 2. JavaScript/Node.js SDK
- **Location**: `src/sdk/javascript/`
- **Installation**: `npm install trustai-sdk`
- **Use Cases**: Web applications, serverless functions, desktop apps
- **Dependencies**: axios, form-data

### 3. Java SDK
- **Location**: `src/sdk/java/`
- **Installation**: Maven/Gradle dependency
- **Use Cases**: Enterprise applications, Android apps, microservices
- **Dependencies**: OkHttp, Jackson, SLF4J

### 4. Go SDK
- **Location**: `src/sdk/go/`
- **Installation**: `go get github.com/trustai/go-sdk`
- **Use Cases**: Cloud-native applications, microservices, high-performance systems
- **Dependencies**: Standard library with optional HTTP client

### 5. C# SDK
- **Location**: `src/sdk/csharp/`
- **Installation**: NuGet package `TrustAI.SDK`
- **Use Cases**: .NET applications, Unity games, Windows services
- **Dependencies**: Newtonsoft.Json, System.Net.Http

### 6. Ruby SDK
- **Location**: `src/sdk/ruby/`
- **Installation**: `gem install trustai_sdk`
- **Use Cases**: Ruby on Rails, web applications, API services
- **Dependencies**: faraday, json, concurrent-ruby

### 7. PHP SDK
- **Location**: `src/sdk/php/`
- **Installation**: Composer `require trustai/sdk`
- **Use Cases**: WordPress, Laravel, Symfony, custom PHP applications
- **Dependencies**: GuzzleHttp, json

## Core Features

All SDKs provide consistent functionality across languages:

### Industry Support
- **Healthcare**: Medical imaging, patient analysis, clinical trials
- **Financial**: Fraud detection, credit risk, portfolio analysis
- **Legal**: Contract analysis, case research, document review
- **Government**: Intelligence analysis, security clearance, threat assessment
- **Research**: Collaboration, data management, publication support

### Core Capabilities
1. **Tenant Management**: Create and manage industry-specific tenants
2. **Workflow Processing**: Execute industry-specific AI workflows
3. **Compliance Assessment**: Evaluate compliance with regulatory frameworks
4. **Feature Access**: Access industry-specific features and capabilities
5. **Platform Information**: Retrieve platform capabilities and supported features

## Common API Pattern

All SDKs follow a consistent API pattern:

```javascript
// JavaScript example
const sdk = new TrustAISDK('https://api.trustai.com', 'your-api-key');
await sdk.initialize();

// Create a healthcare tenant
const tenant = await sdk.baseClient.createTenant({
    tenant_name: 'City General Hospital',
    industry_type: 'healthcare',
    contact_email: 'admin@hospital.com',
    organization_size: 'large'
});

// Process medical imaging
const analysis = await sdk.healthcare.analyzeMedicalImage(imageData, 'chest_xray');

// Assess HIPAA compliance
const compliance = await sdk.baseClient.assessCompliance({
    framework: 'HIPAA',
    tenant_id: tenant.tenant_id,
    config: tenant.configuration
});
```

## SDK-Specific Examples

### Python SDK

```python
import asyncio
from trustai_sdk import TrustAISDK

async def main():
    sdk = TrustAISDK('https://api.trustai.com', 'your-api-key')
    await sdk.initialize()
    
    # Create financial tenant
    tenant = await sdk.base_client.create_tenant(
        tenant_name="Regional Bank",
        industry_type=IndustryType.FINANCIAL,
        contact_email="risk@bank.com"
    )
    
    # Detect fraud
    fraud_result = await sdk.financial.detect_fraud(transaction_data)
    
    print(f"Fraud score: {fraud_result['fraud_score']}")

asyncio.run(main())
```

### Java SDK

```java
import com.trustai.sdk.*;

public class Example {
    public static void main(String[] args) {
        TrustAISDK sdk = new TrustAISDK("https://api.trustai.com", "your-api-key");
        sdk.initialize().thenRun(() -> {
            TenantRequest request = new TenantRequest();
            request.setTenantName("Tech Corp");
            request.setIndustryType("legal");
            request.setContactEmail("legal@techcorp.com");
            
            sdk.createTenant(request).thenAccept(tenant -> {
                System.out.println("Created tenant: " + tenant.getTenantId());
            });
        });
    }
}
```

### Go SDK

```go
package main

import (
    "fmt"
    "trustai-sdk"
)

func main() {
    client := trustai.NewTrustAIClient("https://api.trustai.com", "your-api-key")
    client.Initialize()
    
    // Create government tenant
    req := trustai.TenantRequest{
        TenantName:       "Defense Agency",
        IndustryType:     "government",
        ContactEmail:     "security@defense.gov",
        OrganizationSize: "large",
    }
    
    tenant, err := client.CreateTenant(req)
    if err != nil {
        panic(err)
    }
    
    fmt.Printf("Created tenant: %s\n", tenant.TenantID)
}
```

## Configuration

### Authentication
All SDKs support API key authentication:

```javascript
// Standard API key
const sdk = new TrustAISDK('https://api.trustai.com', 'your-api-key');

// Enterprise OAuth (where supported)
const sdk = new TrustAISDK('https://api.trustai.com', {
    clientId: 'your-client-id',
    clientSecret: 'your-client-secret',
    tokenUrl: 'https://auth.trustai.com/oauth/token'
});

```bash```

### Environment Configuration
# Environment variables
export TRUSTAI_API_BASE_URL=https://api.trustai.com
export TRUSTAI_API_KEY=your-api-key
export TRUSTAI_ENVIRONMENT=production
```

## Error Handling

All SDKs provide consistent error handling:

```javascript
try {
    const result = await sdk.healthcare.analyzeMedicalImage(imageData);
} catch (error) {
    if (error.code === 'COMPLIANCE_ERROR') {
        console.log('Compliance check failed');
    } else if (error.code === 'QUOTA_EXCEEDED') {
        console.log('API quota exceeded');
    } else {
        console.log('General error:', error.message);
    }
}
```

## Best Practices

### 1. Async/Await Pattern
```javascript
// Good - proper async handling
const sdk = new TrustAISDK();
await sdk.initialize();
const result = await sdk.processWorkflow(request);

// Bad - fire and forget
sdk.processWorkflow(request); // No await
```

### 2. Error Handling
```javascript
// Good - comprehensive error handling
try {
    return await sdk.createTenant(request);
} catch (error) {
    if (error.status === 429) {
        // Rate limit - implement backoff
        return await retryWithBackoff(request);
    }
    throw error;
}
```

### 3. Resource Management
```javascript
// Good - proper cleanup
const sdk = new TrustAISDK();
try {
    await sdk.initialize();
    // ... use SDK
} finally {
    await sdk.cleanup();
}
```

### 4. Configuration Management
```javascript
// Good - environment-based config
const sdk = new TrustAISDK(
    process.env.TRUSTAI_API_BASE_URL || 'http://localhost:8000',
    process.env.TRUSTAI_API_KEY
);
```

## Integration Examples

### Web Application (Node.js)
```javascript
const express = require('express');
const { TrustAISDK } = require('trustai-sdk');

const app = express();
const sdk = new TrustAISDK(process.env.TRUSTAI_API_URL, process.env.TRUSTAI_API_KEY);

app.post('/analyze-medical-image', async (req, res) => {
    try {
        const { imageData, analysisType } = req.body;
        const result = await sdk.healthcare.analyzeMedicalImage(imageData, analysisType);
        res.json(result);
    } catch (error) {
        res.status(500).json({ error: error.message });
    }
});
```

### Desktop Application (C#)
```csharp
public class MedicalAnalyzer
{
    private readonly TrustAISDK _sdk;
    
    public MedicalAnalyzer()
    {
        _sdk = new TrustAISDK("https://api.trustai.com", apiKey);
    }
    
    public async Task<AnalysisResult> AnalyzeImageAsync(byte[] imageData)
    {
        return await _sdk.Healthcare.AnalyzeMedicalImage(imageData, "chest_xray");
    }
}
```

### Mobile Application (Java)
```java
public class HealthcareService {
    private final TrustAISDK sdk;
    
    public HealthcareService(Context context) {
        sdk = new TrustAISDK("https://api.trustai.com", getApiKey(context));
    }
    
    public CompletableFuture<Map<String, Object>> analyzePatientRisk(Map<String, Object> patientData) {
        return sdk.getHealthcare().assessPatientRisk(patientData);
    }
}
```

## Testing

Each SDK includes comprehensive test suites:

```bash
# Python
cd src/sdk/python
pip install -r requirements-dev.txt
pytest tests/

# JavaScript
cd src/sdk/javascript
npm install
npm test

# Java
cd src/sdk/java
mvn test

# Go
cd src/sdk/go
go test ./...

# C#
cd src/sdk/csharp
dotnet test

# Ruby
cd src/sdk/ruby
bundle install
rspec

# PHP
cd src/sdk/php
composer install
vendor/bin/phpunit
```

## Performance Optimization

### Connection Pooling
```javascript
// Good - reuse HTTP client
const httpClient = new HttpClient({
    keepAlive: true,
    maxSockets: 10
});
const sdk = new TrustAISDK(url, apiKey, httpClient);
```

### Batch Operations
```javascript
// Good - batch similar operations
const batchRequest = {
    operations: [
        { type: 'fraud_detection', data: transaction1 },
        { type: 'fraud_detection', data: transaction2 },
        { type: 'fraud_detection', data: transaction3 }
    ]
};
const results = await sdk.batchProcess(batchRequest);
```

### Caching
```javascript
// Good - cache platform info
const platformInfo = await cache.get('platform_info') || 
    await sdk.getPlatformInfo();
await cache.set('platform_info', platformInfo, 3600);
```

## Monitoring and Logging

### Structured Logging
```javascript
const logger = winston.createLogger({
    level: 'info',
    format: winston.format.json(),
    transports: [
        new winston.transports.File({ filename: 'trustai.log' })
    ]
});

try {
    const result = await sdk.processWorkflow(request);
    logger.info('Workflow processed', { 
        workflowType: request.workflowType, 
        tenantId: result.tenantId 
    });
} catch (error) {
    logger.error('Workflow failed', { 
        workflowType: request.workflowType, 
        error: error.message 
    });
}
```

### Metrics Collection
```javascript
const promClient = require('prom-client');

const workflowDuration = new promClient.Histogram({
    name: 'trustai_workflow_duration_seconds',
    help: 'Duration of TrustAI workflow processing',
    labelNames: ['workflow_type', 'industry_type']
});

const startTime = Date.now();
// Process workflow
const duration = (Date.now() - startTime) / 1000;
workflowDuration.observe({ 
    workflow_type: request.workflowType,
    industry_type: request.industryType 
}, duration);
```

## Security Considerations

### API Key Management
```javascript
// Good - use environment variables
const apiKey = process.env.TRUSTAI_API_KEY;
if (!apiKey) {
    throw new Error('TRUSTAI_API_KEY environment variable is required');
}

// Bad - hardcoded keys
const apiKey = 'sk-1234567890abcdef'; // Never do this
```

### Input Validation
```javascript
function validateTenantRequest(request) {
    const required = ['tenant_name', 'industry_type', 'contact_email'];
    for (const field of required) {
        if (!request[field]) {
            throw new Error(`Missing required field: ${field}`);
        }
    }
    
    const validIndustries = ['healthcare', 'financial', 'legal', 'government', 'research'];
    if (!validIndustries.includes(request.industry_type.toLowerCase())) {
        throw new Error('Invalid industry type');
    }
}
```

### Data Sanitization
```javascript
function sanitizeInput(input) {
    if (typeof input === 'string') {
        return input.replace(/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '');
    }
    return input;
}
```

## Deployment

### Docker Support
```dockerfile
FROM node:18-alpine

WORKDIR /app
COPY package*.json ./
RUN npm ci --only=production

COPY . .

CMD ["node", "app.js"]
```

### Cloud Deployment
```yaml
# AWS Lambda function
function:
  handler: index.handler
  runtime: nodejs18.x
  environment:
    TRUSTAI_API_URL: https://api.trustai.com
    TRUSTAI_API_KEY: ${ssm:/trustai/api-key}
```

## Support and Documentation

- **Documentation**: https://docs.trustai.com
- **API Reference**: https://api.trustai.com/docs
- **Support**: support@trustai.com
- **GitHub**: https://github.com/trustai/sdk-examples

## Version Compatibility

| SDK Version | API Version | Python | Node.js | Java | Go | C# | Ruby | PHP |
|-------------|-------------|--------|---------|------|----|----|------|-----|
| 2.0.0       | v2         | 3.8+   | 14+     | 8+   | 1.19+ | .NET 6+ | 3.0+ | 7.4+ |
| 1.5.0       | v1.5       | 3.7+   | 12+     | 8+   | 1.16+ | .NET 5+ | 2.7+ | 7.3+ |