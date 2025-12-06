# TrustAI SDK Usage Examples

This directory contains practical examples for using TrustAI SDKs across different programming languages.

## Directory Structure

```
examples/
├── python/          # Python SDK examples
├── javascript/      # JavaScript/Node.js SDK examples
├── java/            # Java SDK examples
├── go/              # Go SDK examples
├── csharp/          # C# SDK examples
├── ruby/            # Ruby SDK examples
├── php/             # PHP SDK examples
└── common/          # Shared examples and utilities
```

## Quick Start Examples

### Python Example - Healthcare Analysis
```python
import asyncio
from trustai_sdk import TrustAISDK, IndustryType

async def healthcare_example():
    # Initialize SDK
    sdk = TrustAISDK("https://api.trustai.com", "your-api-key")
    await sdk.initialize()
    
    # Create a healthcare tenant
    tenant = await sdk.base_client.create_tenant(
        tenant_name="City General Hospital",
        industry_type=IndustryType.HEALTHCARE,
        contact_email="admin@citygeneral.com",
        organization_size="large"
    )
    
    # Analyze medical image
    image_result = await sdk.healthcare.analyze_medical_image(
        image_data=b"simulated_dicom_data",
        analysis_type="chest_ct"
    )
    
    # Assess HIPAA compliance
    compliance = await sdk.base_client.assess_compliance(
        framework="HIPAA",
        tenant_id=tenant["tenant_id"],
        config=tenant["configuration"]
    )
    
    print(f"Analysis: {image_result}")
    print(f"Compliance: {compliance}")

asyncio.run(healthcare_example())
```

### JavaScript Example - Financial Fraud Detection
```javascript
const { TrustAISDK } = require('./src/trustai.js');

async function financialExample() {
    const sdk = new TrustAISDK('https://api.trustai.com', 'your-api-key');
    await sdk.initialize();
    
    // Create financial tenant
    const tenant = await sdk.baseClient.createTenant({
        tenantName: 'Regional Bank',
        industryType: 'financial',
        contactEmail: 'risk@bank.com',
        organizationSize: 'large'
    });
    
    // Detect fraud
    const fraudResult = await sdk.financial.detectFraud({
        transaction_amount: 5000,
        merchant_category: 'electronics',
        location: 'unknown'
    });
    
    console.log('Fraud Analysis:', fraudResult);
}

financialExample().catch(console.error);
```

### Java Example - Legal Contract Analysis
```java
import com.trustai.sdk.*;
import java.util.*;

public class LegalExample {
    public static void main(String[] args) {
        TrustAISDK sdk = new TrustAISDK("https://api.trustai.com", "your-api-key");
        
        sdk.initialize().thenRun(() -> {
            // Create legal tenant
            TenantRequest request = new TenantRequest();
            request.setTenantName("TechCorp Legal");
            request.setIndustryType("legal");
            request.setContactEmail("legal@techcorp.com");
            
            sdk.createTenant(request).thenCompose(tenant -> {
                // Analyze contract
                LegalClient legalClient = sdk.getLegal();
                return legalClient.analyzeContract(
                    "This agreement between TechCorp and Vendor...",
                    "risk_assessment"
                );
            }).thenAccept(result -> {
                System.out.println("Contract Analysis: " + result);
            }).exceptionally(throwable -> {
                System.err.println("Error: " + throwable.getMessage());
                return null;
            });
        });
    }
}
```

### Go Example - Government Intelligence Analysis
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
        TenantName:       "Defense Intelligence Agency",
        IndustryType:     "government",
        ContactEmail:     "intel@defense.gov",
        OrganizationSize: "enterprise",
    }
    
    tenant, err := client.CreateTenant(req)
    if err != nil {
        panic(err)
    }
    
    // Analyze intelligence data
    intelReq := trustai.WorkflowRequest{
        WorkflowType:  "intelligence_analysis",
        IndustryType:  "government",
        Data: map[string]interface{}{
            "threat_level": "elevated",
            "region":       "middle_east",
            "timeframe":    "72_hours",
        },
    }
    
    result, err := client.ProcessWorkflow(intelReq)
    if err != nil {
        panic(err)
    }
    
    fmt.Printf("Intelligence Analysis: %+v\n", result)
}
```

### C# Example - Research Collaboration
```csharp
using TrustAI.SDK;
using System;
using System.Collections.Generic;
using System.Threading.Tasks;

class ResearchExample
{
    static async Task Main(string[] args)
    {
        var sdk = new TrustAISDK("https://api.trustai.com", "your-api-key");
        await sdk.Initialize();
        
        // Create research tenant
        var tenant = await sdk.BaseClient.CreateTenantAsync(new TenantRequest
        {
            TenantName = "University Research Lab",
            IndustryType = "research",
            ContactEmail = "research@university.edu",
            OrganizationSize = "large"
        });
        
        // Facilitate collaboration
        var collaboration = await sdk.Research.FacilitateCollaborationAsync(
            new Dictionary<string, object>
            {
                ["partner_institution"] = "MIT",
                ["research_area"] = "AI Ethics",
                ["data_sharing_level"] = "restricted",
                ["irb_approval"] = "required"
            }
        );
        
        Console.WriteLine($"Collaboration Status: {collaboration}");
    }
}
```

### Ruby Example - Medical Patient Risk Assessment
```ruby
require 'trustai_sdk'

# Initialize SDK
sdk = TrustAI::TrustAISDK.new('https://api.trustai.com', 'your-api-key')
sdk.initialize_sdk

# Create healthcare tenant
tenant = sdk.base_client.create_tenant(
  tenant_name: 'St. Mary\'s Hospital',
  industry_type: 'healthcare',
  contact_email: 'admin@stmarys.org',
  organization_size: 'medium'
)

# Assess patient risk
patient_data = {
  age: 45,
  blood_pressure: 'high',
  cholesterol: 'elevated',
  family_history: 'diabetes'
}

risk_assessment = sdk.healthcare.assess_patient_risk(patient_data)

puts "Patient Risk Assessment:"
puts "Risk Factors: #{risk_assessment[:data][:risk_factors]}"
puts "Recommendations: #{risk_assessment[:data][:recommendations]}"
```

### PHP Example - Financial Credit Risk Assessment
```php
<?php

require_once 'TrustAIClient.php';

use TrustAI\SDK\TrustAISDK;

// Initialize SDK
$sdk = new TrustAISDK('https://api.trustai.com', 'your-api-key');
$sdk->initializeSdk();

// Create financial tenant
$tenant = $sdk->baseClient->createTenant([
    'tenant_name' => 'Community Credit Union',
    'industry_type' => 'financial',
    'contact_email' => 'lending@creditunion.com',
    'organization_size' => 'medium'
]);

// Assess credit risk
$applicantData = [
    'credit_score' => 720,
    'debt_to_income' => 0.35,
    'employment_length' => '5_years',
    'monthly_income' => 5000,
    'existing_debt' => 1750
];

$creditAssessment = $sdk->financial->assessCreditRisk($applicantData);

echo "Credit Assessment Results:\n";
echo "Risk Rating: " . $creditAssessment['data']['risk_rating'] . "\n";
echo "Recommendation: " . $creditAssessment['data']['recommendation'] . "\n";
```

## Advanced Examples

### Multi-Industry Platform Integration
```python
import asyncio
from trustai_sdk import TrustAISDK, IndustryType

class MultiIndustryPlatform:
    def __init__(self, api_key):
        self.sdk = TrustAISDK("https://api.trustai.com", api_key)
        self.tenants = {}
    
    async def setup_platform(self):
        await self.sdk.initialize()
        
        # Create tenants for different industries
        industries = [
            ("Healthcare Network", IndustryType.HEALTHCARE, "admin@health.net"),
            ("Investment Bank", IndustryType.FINANCIAL, "risk@investment.com"),
            ("Law Firm", IndustryType.LEGAL, "partner@lawfirm.com"),
            ("Government Agency", IndustryType.GOVERNMENT, "security@gov.agency"),
            ("Research Institute", IndustryType.RESEARCH, "director@research.edu")
        ]
        
        for name, industry, email in industries:
            tenant = await self.sdk.base_client.create_tenant(
                tenant_name=name,
                industry_type=industry,
                contact_email=email,
                organization_size="large"
            )
            self.tenants[industry.value] = tenant
            print(f"Created tenant for {industry.value}: {tenant['tenant_id']}")
    
    async def process_industry_request(self, industry_type, request_type, data):
        """Route requests to appropriate industry client"""
        if industry_type == "healthcare":
            if request_type == "imaging":
                return await self.sdk.healthcare.analyze_medical_image(data["image_data"])
            elif request_type == "risk":
                return await self.sdk.healthcare.assess_patient_risk(data)
        
        elif industry_type == "financial":
            if request_type == "fraud":
                return await self.sdk.financial.detect_fraud(data)
            elif request_type == "credit":
                return await self.sdk.financial.assess_credit_risk(data)
        
        # Add other industry routing logic...
        
        raise ValueError(f"Unknown industry or request type: {industry_type}, {request_type}")

# Usage
async def main():
    platform = MultiIndustryPlatform("your-api-key")
    await platform.setup_platform()
    
    # Process different types of requests
    imaging_result = await platform.process_industry_request(
        "healthcare", 
        "imaging", 
        {"image_data": b"dicom_data"}
    )
    
    fraud_result = await platform.process_industry_request(
        "financial",
        "fraud",
        {"amount": 5000, "merchant": "electronics"}
    )
    
    print(f"Imaging result: {imaging_result}")
    print(f"Fraud result: {fraud_result}")

asyncio.run(main())
```

### Batch Processing Example
```javascript
const { TrustAISDK } = require('./src/trustai.js');

class BatchProcessor {
    constructor(sdk) {
        this.sdk = sdk;
    }
    
    async processBatch(requests) {
        const results = [];
        const batchSize = 10; // Process in batches
        
        for (let i = 0; i < requests.length; i += batchSize) {
            const batch = requests.slice(i, i + batchSize);
            
            const batchPromises = batch.map(async (request) => {
                try {
                    const result = await this.sdk.baseClient.processWorkflow(request);
                    return { success: true, request, result };
                } catch (error) {
                    return { success: false, request, error: error.message };
                }
            });
            
            const batchResults = await Promise.all(batchPromises);
            results.push(...batchResults);
            
            // Add delay between batches to respect rate limits
            if (i + batchSize < requests.length) {
                await this.delay(1000);
            }
        }
        
        return results;
    }
    
    delay(ms) {
        return new Promise(resolve => setTimeout(resolve, ms));
    }
}

// Usage
async function processTransactionBatch() {
    const sdk = new TrustAISDK('https://api.trustai.com', 'your-api-key');
    await sdk.initialize();
    
    const processor = new BatchProcessor(sdk);
    
    const fraudDetectionRequests = [
        { workflowType: 'fraud_detection', industryType: 'financial', data: { amount: 100, merchant: 'grocery' } },
        { workflowType: 'fraud_detection', industryType: 'financial', data: { amount: 5000, merchant: 'electronics' } },
        // ... more requests
    ];
    
    const results = await processor.processBatch(fraudDetectionRequests);
    
    const successes = results.filter(r => r.success).length;
    const failures = results.filter(r => !r.success).length;
    
    console.log(`Batch processing complete: ${successes} successes, ${failures} failures`);
}

processTransactionBatch().catch(console.error);
```

### Webhook Handler Example
```java
import com.trustai.sdk.*;
import org.springframework.web.bind.annotation.*;
import java.util.*;

@RestController
@RequestMapping("/webhooks")
public class TrustAIWebhookController {
    
    private final TrustAISDK sdk;
    
    public TrustAIWebhookController() {
        this.sdk = new TrustAISDK("https://api.trustai.com", "your-api-key");
    }
    
    @PostMapping("/compliance")
    public ResponseEntity<Map<String, Object>> handleComplianceWebhook(
            @RequestBody Map<String, Object> payload) {
        
        try {
            String tenantId = (String) payload.get("tenant_id");
            String framework = (String) payload.get("framework");
            String status = (String) payload.get("status");
            
            // Handle compliance status update
            if ("non_compliant".equals(status)) {
                // Trigger remediation workflow
                Map<String, Object> remediationRequest = new HashMap<>();
                remediationRequest.put("workflow_type", "compliance_remediation");
                remediationRequest.put("industry_type", "healthcare"); // Get from tenant data
                remediationRequest.put("data", Map.of(
                    "tenant_id", tenantId,
                    "framework", framework,
                    "priority", "high"
                ));
                
                sdk.processWorkflow(remediationRequest).thenAccept(result -> {
                    System.out.println("Remediation workflow triggered for tenant: " + tenantId);
                });
            }
            
            return ResponseEntity.ok(Map.of("status", "processed"));
            
        } catch (Exception e) {
            return ResponseEntity.status(500)
                .body(Map.of("error", e.getMessage()));
        }
    }
}
```

## Error Handling Examples

### Comprehensive Error Handling
```python
import asyncio
from trustai_sdk import TrustAISDK, TrustAIException

async def robust_example():
    sdk = TrustAISDK("https://api.trustai.com", "your-api-key")
    await sdk.initialize()
    
    try:
        # Attempt multiple operations with fallback
        operations = [
            ("imaging", sdk.healthcare.analyze_medical_image),
            ("risk", sdk.healthcare.assess_patient_risk),
            ("compliance", sdk.base_client.assess_compliance)
        ]
        
        results = {}
        for op_name, operation in operations:
            try:
                if op_name == "imaging":
                    result = await operation(b"test_data", "chest_xray")
                elif op_name == "risk":
                    result = await operation({"age": 45, "bp": "high"})
                elif op_name == "compliance":
                    result = await operation("HIPAA", "tenant_123", {})
                
                results[op_name] = {"success": True, "data": result}
                
            except TrustAIException as e:
                if e.code == "RATE_LIMITED":
                    # Wait and retry
                    await asyncio.sleep(60)
                    # Retry logic here
                    results[op_name] = {"success": False, "error": "rate_limited"}
                elif e.code == "INSUFFICIENT_QUOTA":
                    # Handle quota exceeded
                    results[op_name] = {"success": False, "error": "quota_exceeded"}
                else:
                    results[op_name] = {"success": False, "error": str(e)}
            
            except Exception as e:
                # Handle unexpected errors
                results[op_name] = {"success": False, "error": f"unexpected: {str(e)}"}
        
        return results
        
    except Exception as e:
        print(f"Critical error: {e}")
        return {"error": "critical_failure"}

# Run the example
asyncio.run(robust_example())
```

These examples demonstrate the comprehensive capabilities of TrustAI SDKs across different programming languages and use cases. Each example shows best practices for error handling, async operations, and proper SDK usage patterns.