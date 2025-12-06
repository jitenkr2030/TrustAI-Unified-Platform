"""
TrustAI Feature Gating System
Dynamic feature access control based on subscription tiers and usage

Author: MiniMax Agent
Date: 2025-12-06
"""

from enum import Enum
from typing import Dict, List, Optional, Any, Set
from datetime import datetime, timedelta
from pydantic import BaseModel, Field
import asyncio
import logging

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)


class FeatureCategory(Enum):
    """Categories of features in the platform"""
    API_ACCESS = "api_access"
    INDUSTRY_MODULES = "industry_modules"
    COMPLIANCE = "compliance"
    PRIVACY = "privacy"
    ANALYTICS = "analytics"
    INTEGRATIONS = "integrations"
    SUPPORT = "support"
    CUSTOMIZATION = "customization"
    ADVANCED = "advanced"
    GOVERNMENT = "government"


class AccessLevel(Enum):
    """Access levels for features"""
    NONE = "none"
    BASIC = "basic"
    STANDARD = "standard"
    ADVANCED = "advanced"
    ENTERPRISE = "enterprise"
    UNLIMITED = "unlimited"


class FeatureState(Enum):
    """State of a feature gate"""
    ENABLED = "enabled"
    DISABLED = "disabled"
    BETA = "beta"
    DEPRECATED = "deprecated"
    MAINTENANCE = "maintenance"


class FeatureDefinition(BaseModel):
    """Definition of a feature with access requirements"""
    feature_id: str = Field(..., description="Unique feature identifier")
    name: str = Field(..., description="Human-readable feature name")
    category: FeatureCategory = Field(..., description="Feature category")
    description: str = Field(..., description="Feature description")
    required_tier: Optional[str] = Field(None, description="Minimum subscription tier")
    required_compliance: List[str] = Field(default_factory=list, description="Required compliance frameworks")
    access_level: AccessLevel = Field(AccessLevel.BASIC, description="Required access level")
    usage_limits: Dict[str, Any] = Field(default_factory=dict, description="Usage limits per period")
    dependencies: List[str] = Field(default_factory=list, description="Dependent features")
    state: FeatureState = Field(FeatureState.ENABLED, description="Current feature state")
    created_at: datetime = Field(default_factory=datetime.utcnow)
    updated_at: datetime = Field(default_factory=datetime.utcnow)


class FeatureAccess(BaseModel):
    """Access record for a feature"""
    tenant_id: str = Field(..., description="Tenant identifier")
    feature_id: str = Field(..., description="Feature identifier")
    granted_at: datetime = Field(default_factory=datetime.utcnow)
    expires_at: Optional[datetime] = Field(None, description="Access expiration")
    usage_count: int = Field(0, description="Current usage count")
    usage_limit: Optional[int] = Field(None, description="Usage limit for this feature")
    last_accessed: Optional[datetime] = Field(None, description="Last access timestamp")
    is_active: bool = Field(True, description="Whether access is currently active")


class RateLimitRule(BaseModel):
    """Rate limiting rule for API endpoints"""
    endpoint_pattern: str = Field(..., description="API endpoint pattern to match")
    limit_per_minute: int = Field(..., description="Requests per minute limit")
    limit_per_hour: int = Field(..., description="Requests per hour limit")
    limit_per_day: int = Field(..., description="Requests per day limit")
    burst_limit: int = Field(..., description="Burst request limit")
    applies_to: List[str] = Field(default_factory=list, description="Which subscription tiers this applies to")


class FeatureGate:
    """Dynamic feature access control based on subscription"""
    
    def __init__(self):
        self.feature_registry: Dict[str, FeatureDefinition] = {}
        self.tenant_features: Dict[str, Dict[str, FeatureAccess]] = {}
        self.rate_limit_rules: Dict[str, RateLimitRule] = {}
        self._initialize_default_features()
        logger.info("Feature Gate system initialized")
    
    def _initialize_default_features(self):
        """Initialize default platform features"""
        # API Access Features
        self.register_feature(FeatureDefinition(
            feature_id="basic_api_access",
            name="Basic API Access",
            category=FeatureCategory.API_ACCESS,
            description="Access to basic API endpoints",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="advanced_api_access",
            name="Advanced API Access",
            category=FeatureCategory.API_ACCESS,
            description="Access to advanced API endpoints and higher rate limits",
            required_tier="professional",
            access_level=AccessLevel.STANDARD
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="enterprise_api_access",
            name="Enterprise API Access",
            category=FeatureCategory.API_ACCESS,
            description="Unlimited API access with custom endpoints",
            required_tier="enterprise",
            access_level=AccessLevel.UNLIMITED
        ))
        
        # Industry Module Features
        self.register_feature(FeatureDefinition(
            feature_id="single_industry",
            name="Single Industry Module",
            category=FeatureCategory.INDUSTRY_MODULES,
            description="Access to one industry module",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="multi_industry",
            name="Multi-Industry Access",
            category=FeatureCategory.INDUSTRY_MODULES,
            description="Access to multiple industry modules",
            required_tier="professional",
            access_level=AccessLevel.STANDARD
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="all_industries",
            name="All Industries",
            category=FeatureCategory.INDUSTRY_MODULES,
            description="Access to all five industry modules",
            required_tier="enterprise",
            access_level=AccessLevel.UNLIMITED
        ))
        
        # Compliance Features
        self.register_feature(FeatureDefinition(
            feature_id="gdpr_compliance",
            name="GDPR Compliance",
            category=FeatureCategory.COMPLIANCE,
            description="GDPR compliance features and reporting",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="hipaa_compliance",
            name="HIPAA Compliance",
            category=FeatureCategory.COMPLIANCE,
            description="HIPAA compliance for healthcare data",
            required_tier="professional",
            access_level=AccessLevel.STANDARD,
            required_compliance=["HIPAA"]
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="soc2_compliance",
            name="SOC2 Compliance",
            category=FeatureCategory.COMPLIANCE,
            description="SOC2 Type II compliance features",
            required_tier="professional",
            access_level=AccessLevel.STANDARD,
            required_compliance=["SOC2"]
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="fedramp_compliance",
            name="FedRAMP Compliance",
            category=FeatureCategory.COMPLIANCE,
            description="FedRAMP High compliance for government",
            required_tier="government",
            access_level=AccessLevel.ENTERPRISE,
            required_compliance=["FedRAMP"]
        ))
        
        # Privacy Features
        self.register_feature(FeatureDefinition(
            feature_id="basic_encryption",
            name="Basic Encryption",
            category=FeatureCategory.PRIVACY,
            description="Standard encryption for data at rest and in transit",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="tee_processing",
            name="Trusted Execution Environments",
            category=FeatureCategory.PRIVACY,
            description="Hardware-enforced privacy with TEEs",
            required_tier="enterprise",
            access_level=AccessLevel.ADVANCED
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="fhe_inference",
            name="Fully Homomorphic Encryption",
            category=FeatureCategory.PRIVACY,
            description="Computation on encrypted data",
            required_tier="enterprise",
            access_level=AccessLevel.ENTERPRISE
        ))
        
        # Analytics Features
        self.register_feature(FeatureDefinition(
            feature_id="basic_analytics",
            name="Basic Analytics",
            category=FeatureCategory.ANALYTICS,
            description="Basic usage and performance analytics",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="advanced_analytics",
            name="Advanced Analytics",
            category=FeatureCategory.ANALYTICS,
            description="Advanced analytics with custom dashboards",
            required_tier="professional",
            access_level=AccessLevel.STANDARD
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="custom_reports",
            name="Custom Reports",
            category=FeatureCategory.ANALYTICS,
            description="Custom reporting and business intelligence",
            required_tier="enterprise",
            access_level=AccessLevel.ADVANCED
        ))
        
        # Integration Features
        self.register_feature(FeatureDefinition(
            feature_id="basic_integrations",
            name="Basic Integrations",
            category=FeatureCategory.INTEGRATIONS,
            description="Standard third-party integrations",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="custom_integrations",
            name="Custom Integrations",
            category=FeatureCategory.INTEGRATIONS,
            description="Custom API integrations and webhooks",
            required_tier="professional",
            access_level=AccessLevel.STANDARD
        ))
        
        # Support Features
        self.register_feature(FeatureDefinition(
            feature_id="email_support",
            name="Email Support",
            category=FeatureCategory.SUPPORT,
            description="Email-based customer support",
            required_tier="starter",
            access_level=AccessLevel.BASIC
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="priority_support",
            name="Priority Support",
            category=FeatureCategory.SUPPORT,
            description="Priority support with faster response times",
            required_tier="professional",
            access_level=AccessLevel.STANDARD
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="dedicated_support",
            name="Dedicated Support",
            category=FeatureCategory.SUPPORT,
            description="Dedicated support team and SLA guarantees",
            required_tier="enterprise",
            access_level=AccessLevel.ENTERPRISE
        ))
        
        # Customization Features
        self.register_feature(FeatureDefinition(
            feature_id="white_label",
            name="White Label",
            category=FeatureCategory.CUSTOMIZATION,
            description="White-label branding and custom domain",
            required_tier="enterprise",
            access_level=AccessLevel.ENTERPRISE
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="custom_models",
            name="Custom Model Training",
            category=FeatureCategory.CUSTOMIZATION,
            description="Train custom AI models on tenant data",
            required_tier="professional",
            access_level=AccessLevel.STANDARD,
            usage_limits={"monthly": 5}
        ))
        
        # Government-specific Features
        self.register_feature(FeatureDefinition(
            feature_id="government_clearance",
            name="Security Clearance Verification",
            category=FeatureCategory.GOVERNMENT,
            description="Verify government security clearances",
            required_tier="government",
            access_level=AccessLevel.ENTERPRISE,
            required_compliance=["FedRAMP"]
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="dedicated_infrastructure",
            name="Dedicated Infrastructure",
            category=FeatureCategory.GOVERNMENT,
            description="Isolated infrastructure for sensitive workloads",
            required_tier="government",
            access_level=AccessLevel.ENTERPRISE
        ))
        
        # Advanced Features
        self.register_feature(FeatureDefinition(
            feature_id="zk_proofs",
            name="Zero-Knowledge Proofs",
            category=FeatureCategory.ADVANCED,
            description="Generate zero-knowledge proofs for compliance",
            required_tier="enterprise",
            access_level=AccessLevel.ENTERPRISE
        ))
        
        self.register_feature(FeatureDefinition(
            feature_id="federated_learning",
            name="Federated Learning",
            category=FeatureCategory.ADVANCED,
            description="Distributed learning across organizations",
            required_tier="enterprise",
            access_level=AccessLevel.ENTERPRISE
        ))
        
        # Initialize rate limiting rules
        self._initialize_rate_limits()
    
    def _initialize_rate_limits(self):
        """Initialize default rate limiting rules"""
        self.register_rate_limit(RateLimitRule(
            endpoint_pattern="/api/v1/*",
            limit_per_minute=60,
            limit_per_hour=1000,
            limit_per_day=10000,
            burst_limit=10,
            applies_to=["starter"]
        ))
        
        self.register_rate_limit(RateLimitRule(
            endpoint_pattern="/api/v1/*",
            limit_per_minute=300,
            limit_per_hour=10000,
            limit_per_day=100000,
            burst_limit=50,
            applies_to=["professional"]
        ))
        
        self.register_rate_limit(RateLimitRule(
            endpoint_pattern="/api/v1/*",
            limit_per_minute=1000,
            limit_per_hour=50000,
            limit_per_day=1000000,
            burst_limit=100,
            applies_to=["enterprise", "government", "custom"]
        ))
    
    def register_feature(self, feature: FeatureDefinition):
        """Register a new feature in the system"""
        self.feature_registry[feature.feature_id] = feature
        logger.info(f"Registered feature: {feature.feature_id}")
    
    def register_rate_limit(self, rule: RateLimitRule):
        """Register a rate limiting rule"""
        self.rate_limit_rules[rule.endpoint_pattern] = rule
        logger.info(f"Registered rate limit rule for: {rule.endpoint_pattern}")
    
    async def check_feature_access(self, tenant_id: str, feature_id: str, 
                                 tenant_tier: str = None, tenant_compliance: List[str] = None) -> bool:
        """Check if tenant has access to specific feature"""
        try:
            # Get feature definition
            feature = self.feature_registry.get(feature_id)
            if not feature:
                logger.warning(f"Feature {feature_id} not found")
                return False
            
            # Check feature state
            if feature.state != FeatureState.ENABLED:
                logger.info(f"Feature {feature_id} is not enabled")
                return False
            
            # Get tenant access record
            tenant_features = self.tenant_features.get(tenant_id, {})
            access_record = tenant_features.get(feature_id)
            
            # Check if access has expired
            if access_record and access_record.expires_at and access_record.expires_at < datetime.utcnow():
                logger.info(f"Access to feature {feature_id} has expired for tenant {tenant_id}")
                return False
            
            # Check subscription tier requirement
            if feature.required_tier:
                tier_hierarchy = {
                    "starter": 1,
                    "professional": 2,
                    "enterprise": 3,
                    "government": 4,
                    "custom": 5
                }
                
                tenant_tier_level = tier_hierarchy.get(tenant_tier, 0)
                required_tier_level = tier_hierarchy.get(feature.required_tier, 0)
                
                if tenant_tier_level < required_tier_level:
                    logger.info(f"Tenant {tenant_id} tier {tenant_tier} insufficient for feature {feature_id}")
                    return False
            
            # Check compliance requirements
            if feature.required_compliance:
                tenant_compliance_set = set(tenant_compliance or [])
                required_compliance_set = set(feature.required_compliance)
                
                if not required_compliance_set.issubset(tenant_compliance_set):
                    missing_compliance = required_compliance_set - tenant_compliance_set
                    logger.info(f"Tenant {tenant_id} missing compliance: {missing_compliance} for feature {feature_id}")
                    return False
            
            # Check usage limits
            if access_record and access_record.usage_limit:
                if access_record.usage_count >= access_record.usage_limit:
                    logger.info(f"Usage limit exceeded for feature {feature_id} by tenant {tenant_id}")
                    return False
            
            logger.info(f"Feature access granted: {tenant_id} -> {feature_id}")
            return True
            
        except Exception as e:
            logger.error(f"Error checking feature access for {tenant_id}: {e}")
            return False
    
    async def grant_feature_access(self, tenant_id: str, feature_id: str, 
                                 expires_at: Optional[datetime] = None,
                                 usage_limit: Optional[int] = None):
        """Grant access to a feature for a tenant"""
        try:
            # Check if feature exists
            if feature_id not in self.feature_registry:
                raise ValueError(f"Feature {feature_id} not found")
            
            # Create access record
            access_record = FeatureAccess(
                tenant_id=tenant_id,
                feature_id=feature_id,
                expires_at=expires_at,
                usage_limit=usage_limit
            )
            
            # Store access record
            if tenant_id not in self.tenant_features:
                self.tenant_features[tenant_id] = {}
            
            self.tenant_features[tenant_id][feature_id] = access_record
            
            logger.info(f"Granted feature access: {tenant_id} -> {feature_id}")
            
        except Exception as e:
            logger.error(f"Failed to grant feature access for {tenant_id}: {e}")
            raise
    
    async def revoke_feature_access(self, tenant_id: str, feature_id: str):
        """Revoke access to a feature for a tenant"""
        try:
            if tenant_id in self.tenant_features and feature_id in self.tenant_features[tenant_id]:
                del self.tenant_features[tenant_id][feature_id]
                logger.info(f"Revoked feature access: {tenant_id} -> {feature_id}")
            else:
                logger.warning(f"No access record found to revoke: {tenant_id} -> {feature_id}")
                
        except Exception as e:
            logger.error(f"Failed to revoke feature access for {tenant_id}: {e}")
            raise
    
    async def get_available_features(self, tenant_id: str, tenant_tier: str, 
                                   tenant_compliance: List[str] = None) -> List[str]:
        """Get list of available features for tenant's tier"""
        try:
            available_features = []
            
            for feature_id, feature in self.feature_registry.items():
                # Skip if feature is not enabled
                if feature.state != FeatureState.ENABLED:
                    continue
                
                # Check if tenant has access (this will check all requirements)
                if await self.check_feature_access(tenant_id, feature_id, tenant_tier, tenant_compliance):
                    available_features.append(feature_id)
            
            logger.info(f"Available features for {tenant_id}: {len(available_features)} features")
            return available_features
            
        except Exception as e:
            logger.error(f"Failed to get available features for {tenant_id}: {e}")
            return []
    
    async def record_feature_usage(self, tenant_id: str, feature_id: str):
        """Record usage of a feature"""
        try:
            if tenant_id in self.tenant_features and feature_id in self.tenant_features[tenant_id]:
                access_record = self.tenant_features[tenant_id][feature_id]
                access_record.usage_count += 1
                access_record.last_accessed = datetime.utcnow()
                
                logger.debug(f"Recorded usage: {tenant_id} -> {feature_id} (count: {access_record.usage_count})")
                
        except Exception as e:
            logger.error(f"Failed to record feature usage for {tenant_id}: {e}")
    
    async def enforce_api_limits(self, tenant_id: str, endpoint: str, tenant_tier: str) -> Dict[str, Any]:
        """Enforce API rate limits based on subscription"""
        try:
            # Find matching rate limit rule
            matching_rule = None
            for pattern, rule in self.rate_limit_rules.items():
                if self._match_endpoint_pattern(endpoint, pattern):
                    if tenant_tier in rule.applies_to or not rule.applies_to:
                        matching_rule = rule
                        break
            
            if not matching_rule:
                return {"allowed": True, "message": "No rate limit rule matched"}
            
            # In real implementation, would check actual usage from Redis/database
            # For now, just return the limits
            return {
                "allowed": True,
                "limits": {
                    "per_minute": matching_rule.limit_per_minute,
                    "per_hour": matching_rule.limit_per_hour,
                    "per_day": matching_rule.limit_per_day,
                    "burst": matching_rule.burst_limit
                },
                "current_usage": {
                    "per_minute": 0,  # Would be fetched from tracking system
                    "per_hour": 0,
                    "per_day": 0
                }
            }
            
        except Exception as e:
            logger.error(f"Failed to enforce API limits for {tenant_id}: {e}")
            return {"allowed": False, "message": "Error checking rate limits"}
    
    def _match_endpoint_pattern(self, endpoint: str, pattern: str) -> bool:
        """Check if endpoint matches pattern (simple glob matching)"""
        # Simple pattern matching - in real implementation would use more sophisticated matching
        if pattern.endswith("/*"):
            return endpoint.startswith(pattern[:-2])
        return endpoint == pattern
    
    async def get_tenant_usage_summary(self, tenant_id: str) -> Dict[str, Any]:
        """Get usage summary for all tenant features"""
        try:
            tenant_features = self.tenant_features.get(tenant_id, {})
            
            usage_summary = {
                "tenant_id": tenant_id,
                "total_features": len(tenant_features),
                "feature_usage": [],
                "categories": {},
                "total_usage": 0
            }
            
            for feature_id, access_record in tenant_features.items():
                feature = self.feature_registry.get(feature_id)
                if feature:
                    usage_info = {
                        "feature_id": feature_id,
                        "feature_name": feature.name,
                        "category": feature.category.value,
                        "usage_count": access_record.usage_count,
                        "usage_limit": access_record.usage_limit,
                        "last_accessed": access_record.last_accessed.isoformat() if access_record.last_accessed else None
                    }
                    usage_summary["feature_usage"].append(usage_summary)
                    usage_summary["total_usage"] += access_record.usage_count
                    
                    # Track by category
                    category = feature.category.value
                    if category not in usage_summary["categories"]:
                        usage_summary["categories"][category] = {
                            "count": 0,
                            "usage": 0
                        }
                    usage_summary["categories"][category]["count"] += 1
                    usage_summary["categories"][category]["usage"] += access_record.usage_count
            
            return usage_summary
            
        except Exception as e:
            logger.error(f"Failed to get usage summary for {tenant_id}: {e}")
            return {}
    
    async def cleanup_expired_access(self):
        """Clean up expired feature access"""
        try:
            current_time = datetime.utcnow()
            cleaned_count = 0
            
            for tenant_id, features in self.tenant_features.items():
                expired_features = []
                for feature_id, access_record in features.items():
                    if access_record.expires_at and access_record.expires_at < current_time:
                        expired_features.append(feature_id)
                
                for feature_id in expired_features:
                    del features[feature_id]
                    cleaned_count += 1
                    logger.info(f"Cleaned up expired access: {tenant_id} -> {feature_id}")
            
            if cleaned_count > 0:
                logger.info(f"Cleaned up {cleaned_count} expired feature access records")
                
        except Exception as e:
            logger.error(f"Failed to cleanup expired access: {e}")
    
    def get_feature_definitions(self) -> Dict[str, FeatureDefinition]:
        """Get all feature definitions (for admin interface)"""
        return self.feature_registry.copy()
    
    def get_rate_limit_rules(self) -> Dict[str, RateLimitRule]:
        """Get all rate limiting rules (for admin interface)"""
        return self.rate_limit_rules.copy()
    
    async def update_feature_state(self, feature_id: str, new_state: FeatureState):
        """Update feature state (for admin operations)"""
        if feature_id in self.feature_registry:
            self.feature_registry[feature_id].state = new_state
            self.feature_registry[feature_id].updated_at = datetime.utcnow()
            logger.info(f"Updated feature state: {feature_id} -> {new_state.value}")
        else:
            raise ValueError(f"Feature {feature_id} not found")


class FeatureValidator:
    """Validates feature access and enforces restrictions"""
    
    def __init__(self, feature_gate: FeatureGate):
        self.feature_gate = feature_gate
    
    async def validate_request(self, tenant_id: str, endpoint: str, 
                             required_features: List[str], tenant_tier: str,
                             tenant_compliance: List[str] = None) -> Dict[str, Any]:
        """Validate if request meets all feature requirements"""
        try:
            validation_results = {
                "allowed": True,
                "missing_features": [],
                "api_limits": {},
                "recommendations": []
            }
            
            # Check required features
            for feature in required_features:
                has_access = await self.feature_gate.check_feature_access(
                    tenant_id, feature, tenant_tier, tenant_compliance
                )
                if not has_access:
                    validation_results["missing_features"].append(feature)
                    validation_results["allowed"] = False
            
            # Check API rate limits
            api_limits = await self.feature_gate.enforce_api_limits(tenant_id, endpoint, tenant_tier)
            validation_results["api_limits"] = api_limits
            
            if not api_limits.get("allowed", True):
                validation_results["allowed"] = False
            
            # Generate recommendations for missing features
            if validation_results["missing_features"]:
                for feature in validation_results["missing_features"]:
                    feature_def = self.feature_gate.feature_registry.get(feature)
                    if feature_def:
                        validation_results["recommendations"].append({
                            "feature": feature,
                            "name": feature_def.name,
                            "description": feature_def.description,
                            "required_tier": feature_def.required_tier
                        })
            
            return validation_results
            
        except Exception as e:
            logger.error(f"Failed to validate request for {tenant_id}: {e}")
            return {"allowed": False, "error": str(e)}
    
    async def record_usage(self, tenant_id: str, features_used: List[str]):
        """Record usage for features used in request"""
        try:
            for feature in features_used:
                await self.feature_gate.record_feature_usage(tenant_id, feature)
        except Exception as e:
            logger.error(f"Failed to record usage for {tenant_id}: {e}")


class SaaSRateLimiter:
    """Enhanced rate limiting for SaaS API gateway"""
    
    def __init__(self, feature_gate: FeatureGate):
        self.feature_gate = feature_gate
        self.request_counts: Dict[str, Dict[str, int]] = {}  # tenant_id -> time_window -> count
    
    async def check_rate_limit(self, tenant_id: str, endpoint: str, tenant_tier: str) -> Dict[str, Any]:
        """Check if request is within rate limits"""
        try:
            # Get rate limit rules for tenant tier
            rate_limits = await self.feature_gate.enforce_api_limits(tenant_id, endpoint, tenant_tier)
            
            if not rate_limits.get("allowed", True):
                return {
                    "allowed": False,
                    "reason": "Rate limit exceeded",
                    "retry_after": 60  # seconds
                }
            
            # In real implementation, would check actual request counts from Redis
            # and implement sliding window rate limiting
            
            return {
                "allowed": True,
                "remaining": {
                    "per_minute": rate_limits["limits"]["per_minute"],
                    "per_hour": rate_limits["limits"]["per_hour"],
                    "per_day": rate_limits["limits"]["per_day"]
                }
            }
            
        except Exception as e:
            logger.error(f"Failed to check rate limit for {tenant_id}: {e}")
            return {"allowed": True}  # Fail open for availability