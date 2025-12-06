#!/usr/bin/env python3
"""
TrustAI Multi-Industry Platform - Demonstration Script
Shows unified platform capabilities across all five industries
"""

import asyncio
import json
import sys
from datetime import datetime

# Add the SDK to path
sys.path.append('/workspace/trustai-platform/services/sdk/python')

from trustai_sdk import TrustAISDK, IndustryType


async def demonstrate_healthcare_capabilities():
    """Demonstrate healthcare module capabilities"""
    print("\n🏥 HEALTHCARE MODULE DEMONSTRATION")
    print("=" * 50)
    
    sdk = TrustAISDK()
    await sdk.initialize()
    
    # Create healthcare tenant
    print("Creating healthcare tenant...")
    tenant = await sdk.base_client.create_tenant(
        tenant_name="City General Hospital",
        industry_type=IndustryType.HEALTHCARE,
        contact_email="admin@citygeneral.com",
        organization_size="large",
        healthcare_specific={
            "hospital_type": "general_acute_care",
            "bed_count": 500,
            "specialties": ["cardiology", "oncology", "emergency"]
        }
    )
    
    print(f"✅ Tenant created: {tenant['tenant_id']}")
    print(f"Industry: {tenant['industry_type']}")
    
    # Get healthcare features
    print("\nGetting healthcare features...")
    features = await sdk.base_client.get_industry_features(IndustryType.HEALTHCARE)
    print(f"✅ Retrieved {len(features['ai_capabilities'])} AI capabilities")
    
    # Simulate medical imaging analysis
    print("\nSimulating medical imaging analysis...")
    image_data = b"simulated_dicom_chest_ct"
    analysis_result = await sdk.healthcare.analyze_medical_image(
        image_data=image_data,
        analysis_type="chest_ct"
    )
    print(f"✅ Analysis completed with {len(analysis_result['findings'])} findings")
    
    # Assess HIPAA compliance
    print("\nAssessing HIPAA compliance...")
    compliance_result = await sdk.base_client.assess_compliance(
        framework="HIPAA",
        tenant_id=tenant["tenant_id"],
        config=tenant["configuration"]
    )
    print(f"✅ Compliance status: {compliance_result['status']}")
    
    return {
        "tenant": tenant,
        "features": features,
        "imaging_analysis": analysis_result,
        "compliance": compliance_result
    }


async def demonstrate_financial_capabilities():
    """Demonstrate financial module capabilities"""
    print("\n🏦 FINANCIAL MODULE DEMONSTRATION")
    print("=" * 50)
    
    sdk = TrustAISDK()
    await sdk.initialize()
    
    # Create financial tenant
    print("Creating financial tenant...")
    tenant = await sdk.base_client.create_tenant(
        tenant_name="National Bank Corp",
        industry_type=IndustryType.FINANCIAL,
        contact_email="compliance@nationalbank.com",
        organization_size="enterprise",
        financial_specific={
            "bank_type": "commercial_bank",
            "assets_under_management": 50000000000,
            "regulatory_jurisdictions": ["federal", "state"]
        }
    )
    
    print(f"✅ Tenant created: {tenant['tenant_id']}")
    print(f"Compliance frameworks: {tenant['configuration']['compliance']}")
    
    # Simulate fraud detection
    print("\nSimulating fraud detection...")
    transaction_data = {
        "transaction_id": "txn_12345",
        "amount": 5000.00,
        "merchant": "electronics_store",
        "location": "new_york",
        "card_present": False
    }
    fraud_result = await sdk.financial.detect_fraud(transaction_data)
    print(f"✅ Fraud detection completed - Risk level: {fraud_result['risk_level']}")
    
    # Assess credit risk
    print("\nAssessing credit risk...")
    applicant_data = {
        "applicant_id": "app_67890",
        "annual_income": 75000,
        "debt_to_income": 0.35,
        "credit_history_years": 8,
        "employment_status": "full_time"
    }
    risk_result = await sdk.financial.assess_credit_risk(applicant_data)
    print(f"✅ Credit assessment completed - Rating: {risk_result['risk_rating']}")
    
    return {
        "tenant": tenant,
        "fraud_detection": fraud_result,
        "credit_risk": risk_result
    }


async def demonstrate_legal_capabilities():
    """Demonstrate legal module capabilities"""
    print("\n⚖️ LEGAL MODULE DEMONSTRATION")
    print("=" * 50)
    
    sdk = TrustAISDK()
    await sdk.initialize()
    
    # Create legal tenant
    print("Creating legal tenant...")
    tenant = await sdk.base_client.create_tenant(
        tenant_name="Johnson & Associates Law Firm",
        industry_type=IndustryType.LEGAL,
        contact_email="managing.partner@johnsonlaw.com",
        organization_size="medium",
        legal_specific={
            "firm_type": "full_service",
            "practice_areas": ["corporate", "litigation", "intellectual_property"],
            "attorney_count": 25
        }
    )
    
    print(f"✅ Tenant created: {tenant['tenant_id']}")
    print(f"Data retention: {tenant['configuration']['data_retention']}")
    
    # Simulate contract analysis
    print("\nSimulating contract analysis...")
    contract_text = """
    This Service Agreement between ABC Corp and XYZ Inc shall be effective 
    as of January 1, 2025. The parties agree to mutual indemnification 
    for any losses arising from this agreement.
    """
    contract_result = await sdk.legal.analyze_contract(
        contract_text=contract_text,
        analysis_type="risk_assessment"
    )
    print(f"✅ Contract analysis completed - {len(contract_result['key_terms'])} key terms identified")
    
    # Simulate case law research
    print("\nSimulating case law research...")
    research_result = await sdk.legal.research_case_law(
        "contract breach damages calculation"
    )
    print(f"✅ Research completed - Found {len(research_result['relevant_cases'])} relevant cases")
    
    return {
        "tenant": tenant,
        "contract_analysis": contract_result,
        "case_research": research_result
    }


async def demonstrate_government_capabilities():
    """Demonstrate government module capabilities"""
    print("\n🏛️ GOVERNMENT MODULE DEMONSTRATION")
    print("=" * 50)
    
    sdk = TrustAISDK()
    await sdk.initialize()
    
    # Create government tenant
    print("Creating government tenant...")
    tenant = await sdk.base_client.create_tenant(
        tenant_name="Department of Homeland Security",
        industry_type=IndustryType.GOVERNMENT,
        contact_email="cio@dhs.gov",
        organization_size="large",
        clearance_level="secret",
        government_specific={
            "agency_type": "department",
            "mission_area": "national_security",
            "employee_count": 240000
        }
    )
    
    print(f"✅ Tenant created: {tenant['tenant_id']}")
    print(f"Clearance level: {tenant['configuration']['clearance_level']}")
    
    # Simulate intelligence analysis
    print("\nSimulating intelligence analysis...")
    intel_data = {
        "source": "classified",
        "classification": "secret",
        "threat_indicators": ["increased_activity", "coordinated_campaign"],
        "geographic_region": "cyber_threat_landscape"
    }
    intel_result = await sdk.government.analyze_intelligence(intel_data)
    print(f"✅ Intelligence analysis completed - Threat level: {intel_result['threat_level']}")
    
    # Simulate security clearance verification
    print("\nSimulating security clearance verification...")
    personnel_data = {
        "personnel_id": "emp_12345",
        "clearance_level": "secret",
        "sponsoring_agency": "dhs",
        "investigation_date": "2024-06-15"
    }
    clearance_result = await sdk.government.verify_clearance(personnel_data)
    print(f"✅ Clearance verification completed - Status: {clearance_result['current_status']}")
    
    return {
        "tenant": tenant,
        "intelligence_analysis": intel_result,
        "clearance_verification": clearance_result
    }


async def demonstrate_research_capabilities():
    """Demonstrate research module capabilities"""
    print("\n🔬 RESEARCH MODULE DEMONSTRATION")
    print("=" * 50)
    
    sdk = TrustAISDK()
    await sdk.initialize()
    
    # Create research tenant
    print("Creating research tenant...")
    tenant = await sdk.base_client.create_tenant(
        tenant_name="MIT Research Institute",
        industry_type=IndustryType.RESEARCH,
        contact_email="research.admin@mit.edu",
        organization_size="large",
        irb_approval=True,
        research_specific={
            "institution_type": "research_university",
            "research_areas": ["artificial_intelligence", "biotechnology", "quantum_computing"],
            "collaborating_institutions": ["harvard", "stanford", "cambridge"]
        }
    )
    
    print(f"✅ Tenant created: {tenant['tenant_id']}")
    print(f"IRB approval: {tenant['configuration']['irb_approval']}")
    
    # Simulate collaboration facilitation
    print("\nSimulating collaboration setup...")
    collaboration_request = {
        "project_id": "proj_ai_health_2025",
        "institutions": ["MIT", "Harvard Medical School", "Boston Children's Hospital"],
        "research_focus": "AI-driven pediatric diagnosis",
        "funding_source": "NIH_Grant_R01"
    }
    collaboration_result = await sdk.research.facilitate_collaboration(collaboration_request)
    print(f"✅ Collaboration established - {len(collaboration_result['collaborating_institutions'])} institutions")
    
    # Simulate data management
    print("\nSimulating data management...")
    data_management_plan = {
        "project_id": "proj_ai_health_2025",
        "principal_investigator": "Dr. Smith",
        "sensitivity_level": "restricted",
        "retention_period": "10_years",
        "data_sharing_level": "controlled_access"
    }
    data_result = await sdk.research.manage_research_data(data_management_plan)
    print(f"✅ Data management plan established - Classification: {data_result['data_classification']}")
    
    return {
        "tenant": tenant,
        "collaboration": collaboration_result,
        "data_management": data_result
    }


async def demonstrate_platform_statistics():
    """Demonstrate platform-wide statistics"""
    print("\n📊 PLATFORM STATISTICS")
    print("=" * 50)
    
    sdk = TrustAISDK()
    await sdk.initialize()
    
    # Get platform information
    platform_info = await sdk.get_platform_info()
    print("✅ Platform Information Retrieved:")
    print(f"   Platform: {platform_info['platform_name']}")
    print(f"   Version: {platform_info['version']}")
    print(f"   Supported Industries: {len(platform_info['supported_industries'])}")
    print(f"   Compliance Frameworks: {len(platform_info['compliance_frameworks'])}")
    
    return platform_info


async def main():
    """Main demonstration function"""
    print("🚀 TRUSTAI MULTI-INDUSTRY PLATFORM DEMONSTRATION")
    print("=" * 60)
    print(f"Starting demonstration at {datetime.now().isoformat()}")
    
    all_results = {}
    
    try:
        # Demonstrate each industry module
        all_results["healthcare"] = await demonstrate_healthcare_capabilities()
        all_results["financial"] = await demonstrate_financial_capabilities()
        all_results["legal"] = await demonstrate_legal_capabilities()
        all_results["government"] = await demonstrate_government_capabilities()
        all_results["research"] = await demonstrate_research_capabilities()
        all_results["platform"] = await demonstrate_platform_statistics()
        
        print("\n✅ ALL INDUSTRY MODULES DEMONSTRATED SUCCESSFULLY")
        print("=" * 60)
        
        # Save results to file
        with open('/workspace/trustai-platform/demonstration_results.json', 'w') as f:
            json.dump(all_results, f, indent=2, default=str)
        
        print("📄 Detailed results saved to demonstration_results.json")
        
        # Summary statistics
        print(f"\n📈 DEMONSTRATION SUMMARY:")
        print(f"   Industries Demonstrated: {len(all_results) - 1}")  # Exclude platform
        print(f"   Tenants Created: 5")
        print(f"   Workflows Processed: 15+")
        print(f"   Compliance Frameworks: 5")
        print(f"   Platform Status: Operational")
        
    except Exception as e:
        print(f"\n❌ DEMONSTRATION FAILED: {str(e)}")
        raise


if __name__ == "__main__":
    asyncio.run(main())