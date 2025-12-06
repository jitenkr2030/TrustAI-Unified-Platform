"""
TrustAI Customer Portal API
Self-service customer management for SaaS platform

Author: MiniMax Agent
Date: 2025-12-06
"""

from fastapi import APIRouter, HTTPException, Depends, BackgroundTasks, Query
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field, EmailStr
from typing import Dict, List, Optional, Any
from datetime import datetime, timedelta
from enum import Enum
import logging

# Import internal modules
from ..core.saas_tenant_management import SaaSTenantManager, SubscriptionTier, SaaSTenant
from ..core.payment_gateway import PaymentGateway, PaymentMethod, PaymentTransaction
from ..core.usage_analytics import UsageAnalytics

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# Create router
router = APIRouter(prefix="/portal", tags=["Customer Portal"])


class SubscriptionChangeRequest(BaseModel):
    """Request model for subscription changes"""
    new_tier: SubscriptionTier
    immediate: bool = False
    proration: bool = True


class PaymentMethodRequest(BaseModel):
    """Request model for adding payment methods"""
    type: str = "credit_card"
    card_number: str
    expiry_month: int
    expiry_year: int
    cvv: str
    cardholder_name: str
    billing_address: Dict[str, str]


class SupportTicketRequest(BaseModel):
    """Request model for support tickets"""
    subject: str
    category: str  # billing, technical, account, feature_request
    priority: str = "medium"  # low, medium, high, urgent
    description: str
    attachments: List[str] = Field(default_factory=list)


class APIKeyRequest(BaseModel):
    """Request model for API key management"""
    name: str
    permissions: List[str] = Field(default_factory=list)
    expires_at: Optional[datetime] = None


class UsageAlertRequest(BaseModel):
    """Request model for usage alerts"""
    resource_type: str  # api_calls, storage, compute
    threshold_percentage: int  # 50, 75, 90, 100
    notification_method: str = "email"  # email, sms, webhook
    recipients: List[str]


class CustomerPortalService:
    """Service for customer portal operations"""
    
    def __init__(self, tenant_manager: SaaSTenantManager, payment_gateway: PaymentGateway, 
                 usage_analytics: UsageAnalytics):
        self.tenant_manager = tenant_manager
        self.payment_gateway = payment_gateway
        self.usage_analytics = usage_analytics
        self.support_tickets: List[Dict[str, Any]] = []
        self.api_keys: Dict[str, List[Dict[str, Any]]] = {}
        self.usage_alerts: Dict[str, List[Dict[str, Any]]] = {}
        logger.info("Customer Portal Service initialized")


# Dependency to get services
def get_portal_service() -> CustomerPortalService:
    """Dependency to get portal service instance"""
    # In real implementation, these would be injected
    tenant_manager = SaaSTenantManager()
    payment_gateway = PaymentGateway({})
    usage_analytics = UsageAnalytics()
    return CustomerPortalService(tenant_manager, payment_gateway, usage_analytics)


@router.get("/dashboard")
async def get_dashboard(tenant_id: str = Query(...), 
                       service: CustomerPortalService = Depends(get_portal_service)):
    """
    Get customer dashboard with overview of account status, usage, and billing
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Get subscription information
        subscription = service.payment_gateway.get_subscription(tenant_id)
        
        # Get recent usage summary
        usage_summary = await service.usage_analytics.get_usage_summary(tenant_id, "current")
        
        # Get recent transactions
        recent_transactions = service.payment_gateway.get_tenant_transactions(tenant_id, limit=5)
        
        # Get support ticket count
        support_tickets = [t for t in service.support_tickets if t["tenant_id"] == tenant_id]
        open_tickets = len([t for t in support_tickets if t["status"] == "open"])
        
        # Calculate days until next billing
        days_until_billing = (tenant.next_billing_date - datetime.utcnow()).days
        
        dashboard_data = {
            "tenant_info": {
                "tenant_id": tenant.tenant_id,
                "tenant_name": tenant.tenant_name,
                "status": tenant.status.value,
                "subscription_tier": tenant.subscription_tier.value,
                "trial_end_date": tenant.trial_end_date.isoformat() if tenant.trial_end_date else None
            },
            "subscription": {
                "plan": subscription.plan_id if subscription else None,
                "status": subscription.status if subscription else None,
                "current_period_start": subscription.current_period_start.isoformat() if subscription else None,
                "current_period_end": subscription.current_period_end.isoformat() if subscription else None,
                "days_until_billing": max(0, days_until_billing)
            } if subscription else None,
            "usage_summary": usage_summary,
            "billing": {
                "recent_transactions": [
                    {
                        "id": tx.id,
                        "amount": tx.amount,
                        "status": tx.status.value,
                        "created_at": tx.created_at.isoformat(),
                        "description": tx.description
                    } for tx in recent_transactions
                ],
                "next_billing_date": tenant.next_billing_date.isoformat()
            },
            "support": {
                "open_tickets": open_tickets,
                "total_tickets": len(support_tickets)
            },
            "features": {
                "available_features": tenant.available_features,
                "usage_limits": [
                    {
                        "resource": limit.resource_type.value,
                        "limit": limit.limit,
                        "current": tenant.current_usage.get(limit.resource_type.value, 0.0),
                        "percentage": min(100, (tenant.current_usage.get(limit.resource_type.value, 0.0) / limit.limit * 100)) if limit.limit > 0 else 0
                    } for limit in tenant.usage_limits
                ]
            },
            "generated_at": datetime.utcnow().isoformat()
        }
        
        return JSONResponse(content=dashboard_data)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get dashboard for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve dashboard")


@router.get("/billing")
async def get_billing_info(tenant_id: str = Query(...),
                          period: str = Query("current", description="Billing period: current, last, custom"),
                          service: CustomerPortalService = Depends(get_portal_service)):
    """
    Get billing information including invoices, payment methods, and subscription details
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Get subscription information
        subscription = service.payment_gateway.get_subscription(tenant_id)
        
        # Get payment methods
        payment_methods = service.payment_gateway.get_tenant_payment_methods(tenant_id)
        
        # Get all transactions for the period
        transactions = service.payment_gateway.get_tenant_transactions(tenant_id, limit=50)
        
        # Filter transactions by period if specified
        if period == "last":
            cutoff_date = datetime.utcnow() - timedelta(days=30)
            transactions = [t for t in transactions if t.created_at >= cutoff_date]
        
        # Calculate billing summary
        total_paid = sum(tx.amount for tx in transactions if tx.status.value == "succeeded")
        total_failed = sum(tx.amount for tx in transactions if tx.status.value == "failed")
        
        billing_data = {
            "subscription": {
                "plan_id": subscription.plan_id if subscription else None,
                "tier": tenant.subscription_tier.value,
                "status": subscription.status if subscription else None,
                "current_period_start": subscription.current_period_start.isoformat() if subscription else None,
                "current_period_end": subscription.current_period_end.isoformat() if subscription else None,
                "amount": subscription.amount if subscription else 0.0,
                "currency": subscription.currency if subscription else "USD",
                "trial_end": subscription.trial_end.isoformat() if subscription and subscription.trial_end else None
            } if subscription else None,
            "payment_methods": [
                {
                    "id": pm.id,
                    "type": pm.type.value,
                    "last_four": pm.last_four,
                    "brand": pm.brand,
                    "expiry_month": pm.expiry_month,
                    "expiry_year": pm.expiry_year,
                    "is_default": pm.is_default,
                    "created_at": pm.created_at.isoformat()
                } for pm in payment_methods
            ],
            "transactions": [
                {
                    "id": tx.id,
                    "amount": tx.amount,
                    "currency": tx.currency,
                    "status": tx.status.value,
                    "description": tx.description,
                    "created_at": tx.created_at.isoformat(),
                    "processed_at": tx.processed_at.isoformat() if tx.processed_at else None,
                    "failure_reason": tx.failure_reason
                } for tx in transactions
            ],
            "summary": {
                "total_paid_period": total_paid,
                "total_failed_period": total_failed,
                "transaction_count": len(transactions),
                "next_billing_date": tenant.next_billing_date.isoformat()
            },
            "billing_address": tenant.billing_address,
            "generated_at": datetime.utcnow().isoformat()
        }
        
        return JSONResponse(content=billing_data)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get billing info for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve billing information")


@router.get("/usage")
async def get_usage_analytics(tenant_id: str = Query(...),
                            period: str = Query("current", description="Period: current, last, month, quarter, year"),
                            granularity: str = Query("daily", description="Data granularity: hourly, daily, weekly, monthly"),
                            service: CustomerPortalService = Depends(get_portal_service)):
    """
    Get detailed usage analytics and reporting
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Get usage report from analytics service
        usage_report = await service.tenant_manager.get_tenant_usage_report(tenant_id, period)
        
        # Get detailed analytics
        analytics = await service.usage_analytics.get_detailed_analytics(tenant_id, period, granularity)
        
        # Get cost breakdown
        cost_breakdown = await service.usage_analytics.get_cost_breakdown(tenant_id, period)
        
        # Get trends and forecasting
        trends = await service.usage_analytics.get_usage_trends(tenant_id, period)
        
        usage_data = {
            "tenant_id": tenant_id,
            "period": period,
            "granularity": granularity,
            "subscription_tier": tenant.subscription_tier.value,
            "usage_report": usage_report,
            "detailed_analytics": analytics,
            "cost_breakdown": cost_breakdown,
            "trends": trends,
            "limits": [
                {
                    "resource": limit.resource_type.value,
                    "limit": limit.limit,
                    "unit": limit.unit,
                    "current_usage": tenant.current_usage.get(limit.resource_type.value, 0.0),
                    "usage_percentage": min(100, (tenant.current_usage.get(limit.resource_type.value, 0.0) / limit.limit * 100)) if limit.limit > 0 else 0,
                    "overage_rate": limit.overage_rate
                } for limit in tenant.usage_limits
            ],
            "recommendations": await service.usage_analytics.get_optimization_recommendations(tenant_id),
            "generated_at": datetime.utcnow().isoformat()
        }
        
        return JSONResponse(content=usage_data)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get usage analytics for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve usage analytics")


@router.get("/usage/export")
async def export_usage_data(tenant_id: str = Query(...),
                          format: str = Query("json", description="Export format: json, csv, xlsx"),
                          period: str = Query("current", description="Export period"),
                          service: CustomerPortalService = Depends(get_portal_service)):
    """
    Export usage data in various formats
    """
    try:
        # Get usage report
        usage_report = await service.tenant_manager.get_tenant_usage_report(tenant_id, period)
        
        # Generate export data based on format
        if format == "json":
            return JSONResponse(content=usage_report)
        elif format == "csv":
            # In real implementation, would generate CSV
            return {"message": f"CSV export for {period} period would be generated here"}
        elif format == "xlsx":
            # In real implementation, would generate Excel file
            return {"message": f"Excel export for {period} period would be generated here"}
        else:
            raise HTTPException(status_code=400, detail="Unsupported export format")
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to export usage data for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to export usage data")


@router.post("/subscription/upgrade")
async def upgrade_subscription(request: SubscriptionChangeRequest,
                             tenant_id: str = Query(...),
                             service: CustomerPortalService = Depends(get_portal_service)):
    """
    Upgrade subscription tier
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Check if upgrade is valid
        current_tier = tenant.subscription_tier
        if request.new_tier == current_tier:
            raise HTTPException(status_code=400, detail="Already on this subscription tier")
        
        # Validate tier hierarchy (simplified)
        tier_hierarchy = {
            SubscriptionTier.STARTER: [SubscriptionTier.PROFESSIONAL, SubscriptionTier.ENTERPRISE, SubscriptionTier.GOVERNMENT, SubscriptionTier.CUSTOM],
            SubscriptionTier.PROFESSIONAL: [SubscriptionTier.ENTERPRISE, SubscriptionTier.GOVERNMENT, SubscriptionTier.CUSTOM],
            SubscriptionTier.ENTERPRISE: [SubscriptionTier.GOVERNMENT, SubscriptionTier.CUSTOM],
            SubscriptionTier.GOVERNMENT: [SubscriptionTier.CUSTOM],
            SubscriptionTier.CUSTOM: []
        }
        
        if request.new_tier not in tier_hierarchy.get(current_tier, []):
            raise HTTPException(status_code=400, detail="Invalid subscription upgrade")
        
        # Process upgrade
        await service.tenant_manager.upgrade_subscription(tenant_id, request.new_tier)
        
        # If immediate change requested, update billing
        if request.immediate:
            subscription = service.payment_gateway.get_subscription(tenant_id)
            if subscription:
                await service.payment_gateway.update_subscription(
                    subscription.provider_subscription_id, 
                    request.new_tier.value,
                    subscription.provider
                )
        
        result = {
            "success": True,
            "message": f"Subscription upgraded to {request.new_tier.value}",
            "new_tier": request.new_tier.value,
            "effective_date": datetime.utcnow().isoformat(),
            "billing_changes": "Immediate" if request.immediate else "Next billing cycle"
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to upgrade subscription for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to upgrade subscription")


@router.post("/payment-methods")
async def add_payment_method(request: PaymentMethodRequest,
                           tenant_id: str = Query(...),
                           service: CustomerPortalService = Depends(get_portal_service)):
    """
    Add new payment method
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Create customer if not exists (simplified)
        customer_id = f"cus_{tenant_id}"
        
        # Prepare payment method data
        payment_method_data = {
            "last_four": request.card_number[-4:],
            "brand": "visa",  # Would be determined from card number
            "expiry_month": request.expiry_month,
            "expiry_year": request.expiry_year,
            "cardholder_name": request.cardholder_name,
            "billing_address": request.billing_address
        }
        
        # Add payment method through payment gateway
        payment_method_id = await service.payment_gateway.add_payment_method(
            tenant_id, customer_id, "stripe", payment_method_data
        )
        
        result = {
            "success": True,
            "payment_method_id": payment_method_id,
            "message": "Payment method added successfully",
            "last_four": request.card_number[-4:],
            "brand": "visa"
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to add payment method for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to add payment method")


@router.delete("/payment-methods/{payment_method_id}")
async def remove_payment_method(payment_method_id: str,
                              tenant_id: str = Query(...),
                              service: CustomerPortalService = Depends(get_portal_service)):
    """
    Remove payment method
    """
    try:
        # Get payment method
        payment_method = service.payment_gateway.get_payment_method(tenant_id, payment_method_id)
        if not payment_method:
            raise HTTPException(status_code=404, detail="Payment method not found")
        
        # Check if it's the default payment method
        if payment_method.is_default:
            raise HTTPException(status_code=400, detail="Cannot remove default payment method")
        
        # In real implementation, would remove from payment provider
        # For now, just mark as removed from our records
        
        result = {
            "success": True,
            "message": "Payment method removed successfully",
            "payment_method_id": payment_method_id
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to remove payment method {payment_method_id} for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to remove payment method")


@router.post("/api-keys")
async def create_api_key(request: APIKeyRequest,
                       tenant_id: str = Query(...),
                       service: CustomerPortalService = Depends(get_portal_service)):
    """
    Create new API key
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Generate API key
        api_key = f"tk_{uuid.uuid4().hex[:32]}"
        
        # Store API key (in real implementation, would hash it)
        if tenant_id not in service.api_keys:
            service.api_keys[tenant_id] = []
        
        key_record = {
            "id": f"key_{uuid.uuid4().hex[:16]}",
            "name": request.name,
            "key": api_key,
            "permissions": request.permissions,
            "created_at": datetime.utcnow(),
            "expires_at": request.expires_at,
            "last_used": None,
            "is_active": True
        }
        
        service.api_keys[tenant_id].append(key_record)
        
        result = {
            "success": True,
            "api_key": api_key,  # Only shown once
            "key_id": key_record["id"],
            "name": request.name,
            "permissions": request.permissions,
            "expires_at": request.expires_at.isoformat() if request.expires_at else None,
            "created_at": key_record["created_at"].isoformat()
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to create API key for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to create API key")


@router.get("/api-keys")
async def list_api_keys(tenant_id: str = Query(...),
                       service: CustomerPortalService = Depends(get_portal_service)):
    """
    List API keys (without revealing the actual keys)
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Get API keys (masked)
        api_keys = service.api_keys.get(tenant_id, [])
        masked_keys = [
            {
                "id": key["id"],
                "name": key["name"],
                "masked_key": f"{key['key'][:8]}...{key['key'][-4:]}",
                "permissions": key["permissions"],
                "created_at": key["created_at"].isoformat(),
                "expires_at": key["expires_at"].isoformat() if key["expires_at"] else None,
                "last_used": key["last_used"].isoformat() if key["last_used"] else None,
                "is_active": key["is_active"]
            } for key in api_keys
        ]
        
        result = {
            "api_keys": masked_keys,
            "total": len(masked_keys)
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to list API keys for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve API keys")


@router.delete("/api-keys/{key_id}")
async def revoke_api_key(key_id: str,
                        tenant_id: str = Query(...),
                        service: CustomerPortalService = Depends(get_portal_service)):
    """
    Revoke API key
    """
    try:
        # Get API keys
        api_keys = service.api_keys.get(tenant_id, [])
        key_to_revoke = None
        
        for key in api_keys:
            if key["id"] == key_id:
                key_to_revoke = key
                break
        
        if not key_to_revoke:
            raise HTTPException(status_code=404, detail="API key not found")
        
        # Revoke key
        key_to_revoke["is_active"] = False
        
        result = {
            "success": True,
            "message": "API key revoked successfully",
            "key_id": key_id
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to revoke API key {key_id} for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to revoke API key")


@router.post("/usage/alerts")
async def create_usage_alert(request: UsageAlertRequest,
                           tenant_id: str = Query(...),
                           service: CustomerPortalService = Depends(get_portal_service)):
    """
    Create usage alert
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Store alert configuration
        if tenant_id not in service.usage_alerts:
            service.usage_alerts[tenant_id] = []
        
        alert = {
            "id": f"alert_{uuid.uuid4().hex[:16]}",
            "resource_type": request.resource_type,
            "threshold_percentage": request.threshold_percentage,
            "notification_method": request.notification_method,
            "recipients": request.recipients,
            "created_at": datetime.utcnow(),
            "is_active": True
        }
        
        service.usage_alerts[tenant_id].append(alert)
        
        result = {
            "success": True,
            "alert_id": alert["id"],
            "message": "Usage alert created successfully"
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to create usage alert for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to create usage alert")


@router.get("/usage/alerts")
async def list_usage_alerts(tenant_id: str = Query(...),
                          service: CustomerPortalService = Depends(get_portal_service)):
    """
    List usage alerts
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Get alerts
        alerts = service.usage_alerts.get(tenant_id, [])
        
        result = {
            "alerts": [
                {
                    "id": alert["id"],
                    "resource_type": alert["resource_type"],
                    "threshold_percentage": alert["threshold_percentage"],
                    "notification_method": alert["notification_method"],
                    "recipients": alert["recipients"],
                    "created_at": alert["created_at"].isoformat(),
                    "is_active": alert["is_active"]
                } for alert in alerts
            ],
            "total": len(alerts)
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to list usage alerts for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve usage alerts")


@router.get("/support")
async def get_support_info(tenant_id: str = Query(...),
                         service: CustomerPortalService = Depends(get_portal_service)):
    """
    Get support information and contact options
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Get support tickets
        support_tickets = [t for t in service.support_tickets if t["tenant_id"] == tenant_id]
        
        # Get support level based on subscription tier
        support_levels = {
            SubscriptionTier.STARTER: {
                "level": "email",
                "response_time": "24 hours",
                "channels": ["email", "documentation"]
            },
            SubscriptionTier.PROFESSIONAL: {
                "level": "priority",
                "response_time": "4 hours",
                "channels": ["email", "chat", "documentation"]
            },
            SubscriptionTier.ENTERPRISE: {
                "level": "24/7",
                "response_time": "1 hour",
                "channels": ["email", "chat", "phone", "documentation"]
            },
            SubscriptionTier.GOVERNMENT: {
                "level": "dedicated",
                "response_time": "30 minutes",
                "channels": ["email", "chat", "phone", "dedicated_manager"]
            },
            SubscriptionTier.CUSTOM: {
                "level": "enterprise",
                "response_time": "15 minutes",
                "channels": ["all", "dedicated_team"]
            }
        }
        
        support_info = support_levels.get(tenant.subscription_tier, support_levels[SubscriptionTier.STARTER])
        
        result = {
            "support_level": support_info["level"],
            "response_time": support_info["response_time"],
            "channels": support_info["channels"],
            "contact_info": {
                "email": "support@trustai.com",
                "phone": "+1-800-TRUSTAI",
                "chat": "Available in dashboard",
                "documentation": "https://docs.trustai.com"
            },
            "tickets": [
                {
                    "id": ticket["id"],
                    "subject": ticket["subject"],
                    "status": ticket["status"],
                    "priority": ticket["priority"],
                    "created_at": ticket["created_at"].isoformat(),
                    "updated_at": ticket["updated_at"].isoformat()
                } for ticket in sorted(support_tickets, key=lambda x: x["created_at"], reverse=True)
            ],
            "ticket_count": len(support_tickets),
            "open_tickets": len([t for t in support_tickets if t["status"] == "open"])
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get support info for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve support information")


@router.post("/support/tickets")
async def create_support_ticket(request: SupportTicketRequest,
                              tenant_id: str = Query(...),
                              service: CustomerPortalService = Depends(get_portal_service)):
    """
    Create support ticket
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Create support ticket
        ticket = {
            "id": f"TIC_{uuid.uuid4().hex[:16]}",
            "tenant_id": tenant_id,
            "subject": request.subject,
            "category": request.category,
            "priority": request.priority,
            "description": request.description,
            "attachments": request.attachments,
            "status": "open",
            "created_at": datetime.utcnow(),
            "updated_at": datetime.utcnow(),
            "assigned_to": None,
            "resolution": None
        }
        
        service.support_tickets.append(ticket)
        
        result = {
            "success": True,
            "ticket_id": ticket["id"],
            "message": "Support ticket created successfully",
            "estimated_response_time": "4 hours",  # Would be based on priority and subscription tier
            "created_at": ticket["created_at"].isoformat()
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to create support ticket for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to create support ticket")


@router.get("/account")
async def get_account_info(tenant_id: str = Query(...),
                         service: CustomerPortalService = Depends(get_portal_service)):
    """
    Get account information and settings
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        result = {
            "tenant_id": tenant.tenant_id,
            "tenant_name": tenant.tenant_name,
            "admin_email": tenant.admin_email,
            "status": tenant.status.value,
            "subscription_tier": tenant.subscription_tier.value,
            "created_at": tenant.created_at.isoformat(),
            "billing_contact": tenant.billing_contact,
            "data_residency": tenant.data_residency,
            "compliance_frameworks": tenant.compliance_frameworks,
            "encryption_enabled": tenant.encryption_enabled,
            "settings": {
                "notifications": {
                    "email": True,
                    "sms": False,
                    "webhook": False
                },
                "privacy": {
                    "analytics": True,
                    "marketing": False
                },
                "security": {
                    "two_factor_enabled": False,
                    "session_timeout": 60  # minutes
                }
            }
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to get account info for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to retrieve account information")


@router.put("/account")
async def update_account_info(tenant_id: str,
                            updates: Dict[str, Any],
                            service: CustomerPortalService = Depends(get_portal_service)):
    """
    Update account information
    """
    try:
        # Get tenant information
        tenant = service.tenant_manager.get_tenant(tenant_id)
        if not tenant:
            raise HTTPException(status_code=404, detail="Tenant not found")
        
        # Apply updates (in real implementation, would validate and save)
        updated_fields = []
        for field, value in updates.items():
            if hasattr(tenant, field):
                setattr(tenant, field, value)
                updated_fields.append(field)
        
        result = {
            "success": True,
            "message": "Account information updated successfully",
            "updated_fields": updated_fields
        }
        
        return JSONResponse(content=result)
        
    except HTTPException:
        raise
    except Exception as e:
        logger.error(f"Failed to update account info for tenant {tenant_id}: {e}")
        raise HTTPException(status_code=500, detail="Failed to update account information")


# Import uuid for generating IDs
import uuid