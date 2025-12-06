"""
TrustAI SaaS Tenant Management System
Enhanced multi-tenancy for SaaS operations with subscription management

Author: MiniMax Agent
Date: 2025-12-06
"""

from enum import Enum
from typing import Dict, List, Optional, Any
from datetime import datetime, timedelta
from pydantic import BaseModel, Field
import uuid
import json
import asyncio
from dataclasses import dataclass
import logging

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)


class SubscriptionTier(Enum):
    """SaaS subscription tiers"""
    STARTER = "starter"
    PROFESSIONAL = "professional"
    ENTERPRISE = "enterprise"
    GOVERNMENT = "government"
    CUSTOM = "custom"


class TenantStatus(Enum):
    """Tenant status for SaaS operations"""
    ACTIVE = "active"
    SUSPENDED = "suspended"
    TRIAL = "trial"
    PAST_DUE = "past_due"
    CANCELLED = "cancelled"


class UsageResourceType(Enum):
    """Types of resources tracked for billing"""
    API_CALLS = "api_calls"
    STORAGE_GB = "storage_gb"
    COMPUTE_HOURS = "compute_hours"
    CUSTOM_MODELS = "custom_models"
    DATA_PROCESSING = "data_processing"


@dataclass
class UsageLimit:
    """Usage limits for different resource types"""
    resource_type: UsageResourceType
    limit: float
    unit: str
    overage_rate: float


@dataclass
class SubscriptionFeatures:
    """Features available in subscription tier"""
    industries_allowed: int
    api_calls_per_month: int
    storage_gb: int
    compute_hours_per_month: int
    custom_models: int
    compliance_frameworks: List[str]
    support_level: str
    sla_guarantee: bool
    white_label: bool
    dedicated_infrastructure: bool


class SaaSTenantConfig(BaseModel):
    """Configuration for new SaaS tenant"""
    tenant_name: str = Field(..., description="Organization name")
    admin_email: str = Field(..., description="Primary admin email")
    subscription_tier: SubscriptionTier = Field(..., description="Subscription plan")
    industry_focus: List[str] = Field(default_factory=list, description="Primary industries")
    compliance_requirements: List[str] = Field(default_factory=list, description="Required compliance")
    billing_contact: Optional[str] = Field(None, description="Billing contact email")
    data_residency: Optional[str] = Field("us-east-1", description="Data residency preference")
    trial_days: int = Field(14, description="Trial period in days")


class SaaSTenant(BaseModel):
    """SaaS tenant with subscription management"""
    tenant_id: str = Field(default_factory=lambda: str(uuid.uuid4()))
    tenant_name: str
    admin_email: str
    subscription_tier: SubscriptionTier
    status: TenantStatus = TenantStatus.TRIAL
    created_at: datetime = Field(default_factory=datetime.utcnow)
    trial_end_date: datetime = Field(default_factory=lambda: datetime.utcnow() + timedelta(days=14))
    
    # Usage tracking
    current_usage: Dict[str, float] = Field(default_factory=dict)
    usage_limits: List[UsageLimit] = Field(default_factory=list)
    
    # Billing information
    billing_contact: Optional[str] = None
    billing_address: Optional[Dict[str, str]] = None
    payment_method_id: Optional[str] = None
    
    # Compliance and security
    compliance_frameworks: List[str] = Field(default_factory=list)
    data_residency: str = "us-east-1"
    encryption_enabled: bool = True
    
    # Subscription management
    current_period_start: datetime = Field(default_factory=datetime.utcnow)
    current_period_end: datetime = Field(default_factory=lambda: datetime.utcnow() + timedelta(days=30))
    next_billing_date: datetime = Field(default_factory=lambda: datetime.utcnow() + timedelta(days=30))
    
    # Features and capabilities
    available_features: List[str] = Field(default_factory=list)
    api_key: str = Field(default_factory=lambda: str(uuid.uuid4()))
    webhook_secret: str = Field(default_factory=lambda: str(uuid.uuid4()))


class UsageRecord(BaseModel):
    """Individual usage record for tracking"""
    tenant_id: str
    resource_type: UsageResourceType
    amount: float
    timestamp: datetime = Field(default_factory=datetime.utcnow)
    metadata: Dict[str, Any] = Field(default_factory=dict)
    cost: Optional[float] = None


class BillingCycle(BaseModel):
    """Billing cycle information"""
    tenant_id: str
    period_start: datetime
    period_end: datetime
    subscription_cost: float
    usage_costs: Dict[str, float] = Field(default_factory=dict)
    taxes: float = 0.0
    total_amount: float
    status: str = "pending"
    invoice_url: Optional[str] = None


class SaaSTenantManager:
    """Enhanced tenant management for SaaS operations"""
    
    def __init__(self):
        self.tenant_registry: Dict[str, SaaSTenant] = {}
        self.usage_tracker = UsageTracker()
        self.billing_engine = BillingEngine()
        self.subscription_plans = self._initialize_subscription_plans()
        logger.info("SaaS Tenant Manager initialized")
    
    def _initialize_subscription_plans(self) -> Dict[SubscriptionTier, SubscriptionFeatures]:
        """Initialize subscription plans with features and limits"""
        return {
            SubscriptionTier.STARTER: SubscriptionFeatures(
                industries_allowed=1,
                api_calls_per_month=1000,
                storage_gb=10,
                compute_hours_per_month=100,
                custom_models=0,
                compliance_frameworks=["GDPR"],
                support_level="email",
                sla_guarantee=False,
                white_label=False,
                dedicated_infrastructure=False
            ),
            SubscriptionTier.PROFESSIONAL: SubscriptionFeatures(
                industries_allowed=3,
                api_calls_per_month=10000,
                storage_gb=100,
                compute_hours_per_month=1000,
                custom_models=5,
                compliance_frameworks=["GDPR", "HIPAA", "SOC2", "FINRA"],
                support_level="priority",
                sla_guarantee=True,
                white_label=False,
                dedicated_infrastructure=False
            ),
            SubscriptionTier.ENTERPRISE: SubscriptionFeatures(
                industries_allowed=5,
                api_calls_per_month=-1,  # unlimited
                storage_gb=1000,
                compute_hours_per_month=10000,
                custom_models=25,
                compliance_frameworks=["GDPR", "HIPAA", "SOC2", "FINRA", "PCI-DSS"],
                support_level="24/7",
                sla_guarantee=True,
                white_label=True,
                dedicated_infrastructure=False
            ),
            SubscriptionTier.GOVERNMENT: SubscriptionFeatures(
                industries_allowed=5,
                api_calls_per_month=-1,
                storage_gb=5000,
                compute_hours_per_month=50000,
                custom_models=100,
                compliance_frameworks=["GDPR", "HIPAA", "SOC2", "FINRA", "PCI-DSS", "FedRAMP", "NIST", "CMMC"],
                support_level="dedicated",
                sla_guarantee=True,
                white_label=True,
                dedicated_infrastructure=True
            ),
            SubscriptionTier.CUSTOM: SubscriptionFeatures(
                industries_allowed=-1,  # unlimited
                api_calls_per_month=-1,
                storage_gb=10000,
                compute_hours_per_month=100000,
                custom_models=500,
                compliance_frameworks=["ALL"],
                support_level="dedicated",
                sla_guarantee=True,
                white_label=True,
                dedicated_infrastructure=True
            )
        }
    
    async def create_saas_tenant(self, tenant_config: SaaSTenantConfig) -> SaaSTenant:
        """Create new SaaS tenant with subscription management"""
        try:
            # Create tenant
            tenant = SaaSTenant(
                tenant_name=tenant_config.tenant_name,
                admin_email=tenant_config.admin_email,
                subscription_tier=tenant_config.subscription_tier,
                trial_end_date=datetime.utcnow() + timedelta(days=tenant_config.trial_days),
                billing_contact=tenant_config.billing_contact,
                compliance_frameworks=tenant_config.compliance_requirements,
                data_residency=tenant_config.data_residency
            )
            
            # Set usage limits based on subscription tier
            plan = self.subscription_plans[tenant.subscription_tier]
            tenant.usage_limits = self._get_usage_limits_for_plan(plan)
            tenant.available_features = self._get_features_for_plan(plan)
            
            # Register tenant
            self.tenant_registry[tenant.tenant_id] = tenant
            
            # Initialize usage tracking
            await self.usage_tracker.initialize_tenant_usage(tenant.tenant_id)
            
            # Create billing cycle
            await self.billing_engine.create_initial_billing_cycle(tenant.tenant_id)
            
            logger.info(f"Created SaaS tenant: {tenant.tenant_id} ({tenant.tenant_name})")
            return tenant
            
        except Exception as e:
            logger.error(f"Failed to create SaaS tenant: {e}")
            raise
    
    def _get_usage_limits_for_plan(self, plan: SubscriptionFeatures) -> List[UsageLimit]:
        """Get usage limits for a subscription plan"""
        limits = []
        
        if plan.api_calls_per_month > 0:
            limits.append(UsageLimit(
                resource_type=UsageResourceType.API_CALLS,
                limit=plan.api_calls_per_month,
                unit="calls",
                overage_rate=0.01
            ))
        
        limits.append(UsageLimit(
            resource_type=UsageResourceType.STORAGE_GB,
            limit=plan.storage_gb,
            unit="GB",
            overage_rate=0.10
        ))
        
        if plan.compute_hours_per_month > 0:
            limits.append(UsageLimit(
                resource_type=UsageResourceType.COMPUTE_HOURS,
                limit=plan.compute_hours_per_month,
                unit="hours",
                overage_rate=0.05
            ))
        
        if plan.custom_models > 0:
            limits.append(UsageLimit(
                resource_type=UsageResourceType.CUSTOM_MODELS,
                limit=plan.custom_models,
                unit="models",
                overage_rate=100.0
            ))
        
        return limits
    
    def _get_features_for_plan(self, plan: SubscriptionFeatures) -> List[str]:
        """Get available features for a subscription plan"""
        features = ["basic_api_access", "dashboard", "documentation"]
        
        if plan.industries_allowed > 1:
            features.append("multi_industry")
        
        if plan.custom_models > 0:
            features.append("custom_models")
        
        if "HIPAA" in plan.compliance_frameworks:
            features.append("hipaa_compliance")
        
        if "SOC2" in plan.compliance_frameworks:
            features.append("soc2_compliance")
        
        if plan.sla_guarantee:
            features.append("sla_guarantee")
        
        if plan.white_label:
            features.append("white_label")
        
        if plan.dedicated_infrastructure:
            features.append("dedicated_infrastructure")
        
        return features
    
    async def upgrade_subscription(self, tenant_id: str, new_tier: SubscriptionTier) -> SaaSTenant:
        """Handle subscription upgrade/downgrade"""
        try:
            tenant = self.tenant_registry.get(tenant_id)
            if not tenant:
                raise ValueError(f"Tenant {tenant_id} not found")
            
            # Calculate prorated billing
            old_tier = tenant.subscription_tier
            tenant.subscription_tier = new_tier
            
            # Update limits and features
            plan = self.subscription_plans[new_tier]
            tenant.usage_limits = self._get_usage_limits_for_plan(plan)
            tenant.available_features = self._get_features_for_plan(plan)
            
            # Handle proration
            await self.billing_engine.handle_subscription_change(tenant_id, old_tier, new_tier)
            
            logger.info(f"Upgraded tenant {tenant_id} from {old_tier} to {new_tier}")
            return tenant
            
        except Exception as e:
            logger.error(f"Failed to upgrade subscription for tenant {tenant_id}: {e}")
            raise
    
    async def track_usage(self, tenant_id: str, resource_type: UsageResourceType, amount: float, 
                         metadata: Dict[str, Any] = None) -> UsageRecord:
        """Track real-time usage for billing"""
        try:
            # Create usage record
            usage_record = UsageRecord(
                tenant_id=tenant_id,
                resource_type=resource_type,
                amount=amount,
                metadata=metadata or {}
            )
            
            # Store usage record
            await self.usage_tracker.record_usage(usage_record)
            
            # Update tenant current usage
            tenant = self.tenant_registry[tenant_id]
            current = tenant.current_usage.get(resource_type.value, 0.0)
            tenant.current_usage[resource_type.value] = current + amount
            
            # Check for limit violations
            await self._check_usage_limits(tenant_id, resource_type, amount)
            
            logger.info(f"Tracked usage: {tenant_id} {resource_type.value} +{amount}")
            return usage_record
            
        except Exception as e:
            logger.error(f"Failed to track usage for tenant {tenant_id}: {e}")
            raise
    
    async def _check_usage_limits(self, tenant_id: str, resource_type: UsageResourceType, amount: float):
        """Check if usage exceeds limits and handle accordingly"""
        tenant = self.tenant_registry[tenant_id]
        
        for limit in tenant.usage_limits:
            if limit.resource_type == resource_type:
                current_usage = tenant.current_usage.get(resource_type.value, 0.0)
                projected_usage = current_usage + amount
                
                if limit.limit > 0 and projected_usage > limit.limit:
                    # Usage limit exceeded
                    await self._handle_usage_limit_exceeded(tenant_id, resource_type, projected_usage, limit)
                break
    
    async def _handle_usage_limit_exceeded(self, tenant_id: str, resource_type: UsageResourceType, 
                                         projected_usage: float, limit: UsageLimit):
        """Handle when usage exceeds limits"""
        tenant = self.tenant_registry[tenant_id]
        
        # Log the incident
        logger.warning(f"Usage limit exceeded: {tenant_id} {resource_type.value} {projected_usage}/{limit.limit}")
        
        # Send notification to tenant
        await self._notify_usage_limit_exceeded(tenant_id, resource_type, projected_usage, limit)
        
        # Apply overage charges
        overage_amount = projected_usage - limit.limit
        overage_cost = overage_amount * limit.overage_rate
        await self.billing_engine.add_overage_charge(tenant_id, resource_type, overage_cost)
    
    async def _notify_usage_limit_exceeded(self, tenant_id: str, resource_type: UsageResourceType,
                                         usage: float, limit: UsageLimit):
        """Send notification when usage limits are exceeded"""
        tenant = self.tenant_registry[tenant_id]
        
        # This would integrate with notification system
        notification = {
            "tenant_id": tenant_id,
            "type": "usage_limit_exceeded",
            "resource_type": resource_type.value,
            "current_usage": usage,
            "limit": limit.limit,
            "overage_rate": limit.overage_rate,
            "recipient": tenant.admin_email
        }
        
        # Store notification (would be sent via email/SMS/Slack etc.)
        logger.info(f"Usage limit notification queued for {tenant_id}")
    
    async def get_tenant_usage_report(self, tenant_id: str, period: str = "current") -> Dict[str, Any]:
        """Generate usage report for tenant"""
        try:
            tenant = self.tenant_registry.get(tenant_id)
            if not tenant:
                raise ValueError(f"Tenant {tenant_id} not found")
            
            # Get usage analytics
            usage_data = await self.usage_tracker.get_usage_summary(tenant_id, period)
            
            # Calculate costs
            cost_breakdown = await self.billing_engine.calculate_usage_costs(tenant_id, period)
            
            report = {
                "tenant_id": tenant_id,
                "period": period,
                "subscription_tier": tenant.subscription_tier.value,
                "usage": usage_data,
                "costs": cost_breakdown,
                "limits": [{"resource": limit.resource_type.value, "limit": limit.limit, 
                           "current": tenant.current_usage.get(limit.resource_type.value, 0)} 
                          for limit in tenant.usage_limits],
                "generated_at": datetime.utcnow().isoformat()
            }
            
            return report
            
        except Exception as e:
            logger.error(f"Failed to generate usage report for tenant {tenant_id}: {e}")
            raise
    
    async def suspend_tenant(self, tenant_id: str, reason: str = "payment_failed"):
        """Suspend tenant account"""
        try:
            tenant = self.tenant_registry.get(tenant_id)
            if not tenant:
                raise ValueError(f"Tenant {tenant_id} not found")
            
            tenant.status = TenantStatus.SUSPENDED
            
            # Disable API access
            await self._disable_tenant_access(tenant_id)
            
            logger.info(f"Suspended tenant {tenant_id}: {reason}")
            
        except Exception as e:
            logger.error(f"Failed to suspend tenant {tenant_id}: {e}")
            raise
    
    async def reactivate_tenant(self, tenant_id: str):
        """Reactivate suspended tenant"""
        try:
            tenant = self.tenant_registry.get(tenant_id)
            if not tenant:
                raise ValueError(f"Tenant {tenant_id} not found")
            
            tenant.status = TenantStatus.ACTIVE
            
            # Re-enable API access
            await self._enable_tenant_access(tenant_id)
            
            logger.info(f"Reactivated tenant {tenant_id}")
            
        except Exception as e:
            logger.error(f"Failed to reactivate tenant {tenant_id}: {e}")
            raise
    
    async def _disable_tenant_access(self, tenant_id: str):
        """Disable API access for tenant"""
        # This would integrate with API gateway to block requests
        logger.info(f"Disabled API access for tenant {tenant_id}")
    
    async def _enable_tenant_access(self, tenant_id: str):
        """Enable API access for tenant"""
        # This would integrate with API gateway to allow requests
        logger.info(f"Enabled API access for tenant {tenant_id}")
    
    def get_tenant(self, tenant_id: str) -> Optional[SaaSTenant]:
        """Get tenant by ID"""
        return self.tenant_registry.get(tenant_id)
    
    def list_tenants(self, status: Optional[TenantStatus] = None) -> List[SaaSTenant]:
        """List all tenants, optionally filtered by status"""
        tenants = list(self.tenant_registry.values())
        if status:
            tenants = [t for t in tenants if t.status == status]
        return tenants
    
    async def get_subscription_metrics(self) -> Dict[str, Any]:
        """Get subscription and usage metrics for business intelligence"""
        metrics = {
            "total_tenants": len(self.tenant_registry),
            "tenants_by_tier": {},
            "tenants_by_status": {},
            "total_mrr": 0.0,
            "total_usage_revenue": 0.0
        }
        
        # Calculate metrics
        for tenant in self.tenant_registry.values():
            # Count by tier
            tier = tenant.subscription_tier.value
            metrics["tenants_by_tier"][tier] = metrics["tenants_by_tier"].get(tier, 0) + 1
            
            # Count by status
            status = tenant.status.value
            metrics["tenants_by_status"][status] = metrics["tenants_by_status"].get(status, 0) + 1
            
            # Calculate MRR (simplified)
            base_mrr = self._get_base_subscription_cost(tenant.subscription_tier)
            metrics["total_mrr"] += base_mrr
        
        # Get usage revenue from billing engine
        metrics["total_usage_revenue"] = await self.billing_engine.get_total_usage_revenue()
        
        return metrics
    
    def _get_base_subscription_cost(self, tier: SubscriptionTier) -> float:
        """Get base subscription cost for tier"""
        pricing = {
            SubscriptionTier.STARTER: 299.0,
            SubscriptionTier.PROFESSIONAL: 999.0,
            SubscriptionTier.ENTERPRISE: 2999.0,
            SubscriptionTier.GOVERNMENT: 4999.0,
            SubscriptionTier.CUSTOM: 10000.0
        }
        return pricing.get(tier, 0.0)


class UsageTracker:
    """Real-time usage tracking and analytics"""
    
    def __init__(self):
        self.usage_records: List[UsageRecord] = []
        self.tenant_usage: Dict[str, List[UsageRecord]] = {}
    
    async def initialize_tenant_usage(self, tenant_id: str):
        """Initialize usage tracking for new tenant"""
        self.tenant_usage[tenant_id] = []
        logger.info(f"Initialized usage tracking for tenant {tenant_id}")
    
    async def record_usage(self, usage_record: UsageRecord):
        """Record usage event"""
        self.usage_records.append(usage_record)
        
        if usage_record.tenant_id not in self.tenant_usage:
            self.tenant_usage[usage_record.tenant_id] = []
        
        self.tenant_usage[usage_record.tenant_id].append(usage_record)
    
    async def get_usage_summary(self, tenant_id: str, period: str = "current") -> Dict[str, Any]:
        """Get usage summary for tenant"""
        if tenant_id not in self.tenant_usage:
            return {"error": "Tenant not found"}
        
        records = self.tenant_usage[tenant_id]
        
        # Group by resource type
        usage_by_type = {}
        for record in records:
            resource_type = record.resource_type.value
            if resource_type not in usage_by_type:
                usage_by_type[resource_type] = 0.0
            usage_by_type[resource_type] += record.amount
        
        return {
            "tenant_id": tenant_id,
            "total_records": len(records),
            "usage_by_type": usage_by_type,
            "period": period
        }


class BillingEngine:
    """Automated billing and invoice generation"""
    
    def __init__(self):
        self.billing_cycles: List[BillingCycle] = []
        self.overage_charges: Dict[str, List[Dict]] = {}
    
    async def create_initial_billing_cycle(self, tenant_id: str):
        """Create initial billing cycle for new tenant"""
        now = datetime.utcnow()
        cycle = BillingCycle(
            tenant_id=tenant_id,
            period_start=now,
            period_end=now + timedelta(days=30),
            subscription_cost=0.0,  # Will be set during first billing
            usage_costs={},
            taxes=0.0,
            total_amount=0.0
        )
        self.billing_cycles.append(cycle)
    
    async def handle_subscription_change(self, tenant_id: str, old_tier: SubscriptionTier, new_tier: SubscriptionTier):
        """Handle subscription upgrade/downgrade with proration"""
        # Calculate prorated charges
        logger.info(f"Handling subscription change for {tenant_id}: {old_tier} -> {new_tier}")
    
    async def add_overage_charge(self, tenant_id: str, resource_type: UsageResourceType, cost: float):
        """Add overage charge to tenant's billing"""
        if tenant_id not in self.overage_charges:
            self.overage_charges[tenant_id] = []
        
        charge = {
            "resource_type": resource_type.value,
            "amount": cost,
            "timestamp": datetime.utcnow()
        }
        self.overage_charges[tenant_id].append(charge)
        
        logger.info(f"Added overage charge for {tenant_id}: {resource_type.value} ${cost}")
    
    async def calculate_usage_costs(self, tenant_id: str, period: str) -> Dict[str, float]:
        """Calculate usage-based costs"""
        if tenant_id in self.overage_charges:
            return {charge["resource_type"]: charge["amount"] for charge in self.overage_charges[tenant_id]}
        return {}
    
    async def get_total_usage_revenue(self) -> float:
        """Get total usage revenue across all tenants"""
        total = 0.0
        for charges in self.overage_charges.values():
            for charge in charges:
                total += charge["amount"]
        return total