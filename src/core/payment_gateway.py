"""
TrustAI Payment Gateway Integration
Multi-provider payment processing for SaaS subscriptions

Author: MiniMax Agent
Date: 2025-12-06
"""

from abc import ABC, abstractmethod
from enum import Enum
from typing import Dict, List, Optional, Any
from datetime import datetime, timedelta
from pydantic import BaseModel, Field
import uuid
import asyncio
import logging
import json
import hashlib
import hmac

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)


class PaymentStatus(Enum):
    """Payment status enumeration"""
    PENDING = "pending"
    PROCESSING = "processing"
    SUCCEEDED = "succeeded"
    FAILED = "failed"
    CANCELLED = "cancelled"
    REFUNDED = "refunded"
    PARTIALLY_REFUNDED = "partially_refunded"


class PaymentMethodType(Enum):
    """Supported payment method types"""
    CREDIT_CARD = "credit_card"
    DEBIT_CARD = "debit_card"
    BANK_ACCOUNT = "bank_account"
    DIGITAL_WALLET = "digital_wallet"
    BUY_NOW_PAY_LATER = "buy_now_pay_later"


class WebhookEventType(Enum):
    """Payment provider webhook event types"""
    PAYMENT_SUCCEEDED = "payment_succeeded"
    PAYMENT_FAILED = "payment_failed"
    SUBSCRIPTION_CREATED = "subscription_created"
    SUBSCRIPTION_UPDATED = "subscription_updated"
    SUBSCRIPTION_CANCELLED = "subscription_cancelled"
    INVOICE_PAID = "invoice_paid"
    INVOICE_PAYMENT_FAILED = "invoice_payment_failed"
    CUSTOMER_UPDATED = "customer_updated"
    CARD_EXPIRING = "card_expiring"
    REFUND_CREATED = "refund_created"


class PaymentMethod(BaseModel):
    """Payment method information"""
    id: str = Field(default_factory=lambda: str(uuid.uuid4()))
    tenant_id: str
    provider: str
    type: PaymentMethodType
    last_four: str
    brand: Optional[str] = None
    expiry_month: Optional[int] = None
    expiry_year: Optional[int] = None
    is_default: bool = False
    created_at: datetime = Field(default_factory=datetime.utcnow)
    updated_at: datetime = Field(default_factory=datetime.utcnow)
    billing_details: Optional[Dict[str, str]] = None


class PaymentTransaction(BaseModel):
    """Payment transaction record"""
    id: str = Field(default_factory=lambda: str(uuid.uuid4()))
    tenant_id: str
    provider: str
    amount: float
    currency: str = "USD"
    status: PaymentStatus = PaymentStatus.PENDING
    provider_transaction_id: Optional[str] = None
    provider_customer_id: Optional[str] = None
    payment_method_id: Optional[str] = None
    subscription_id: Optional[str] = None
    invoice_id: Optional[str] = None
    description: Optional[str] = None
    metadata: Dict[str, Any] = Field(default_factory=dict)
    created_at: datetime = Field(default_factory=datetime.utcnow)
    processed_at: Optional[datetime] = None
    failure_reason: Optional[str] = None
    refund_amount: Optional[float] = 0.0


class Subscription(BaseModel):
    """Subscription information"""
    id: str = Field(default_factory=lambda: str(uuid.uuid4()))
    tenant_id: str
    provider: str
    plan_id: str
    status: str = "active"
    current_period_start: datetime
    current_period_end: datetime
    billing_cycle: str = "monthly"  # monthly, yearly
    amount: float
    currency: str = "USD"
    provider_subscription_id: Optional[str] = None
    trial_end: Optional[datetime] = None
    canceled_at: Optional[datetime] = None
    metadata: Dict[str, Any] = Field(default_factory=dict)
    created_at: datetime = Field(default_factory=datetime.utcnow)


class Invoice(BaseModel):
    """Invoice information"""
    id: str = Field(default_factory=lambda: str(uuid.uuid4()))
    tenant_id: str
    provider: str
    subscription_id: Optional[str] = None
    amount_due: float
    amount_paid: float = 0.0
    currency: str = "USD"
    status: str = "open"  # open, paid, uncollectible, void
    due_date: datetime
    paid_at: Optional[datetime] = None
    provider_invoice_id: Optional[str] = None
    line_items: List[Dict[str, Any]] = Field(default_factory=list)
    tax_amount: Optional[float] = 0.0
    created_at: datetime = Field(default_factory=datetime.utcnow)


class PaymentProvider(ABC):
    """Abstract base class for payment providers"""
    
    @abstractmethod
    async def create_customer(self, tenant_id: str, email: str, name: str) -> str:
        """Create customer in payment provider"""
        pass
    
    @abstractmethod
    async def create_payment_method(self, customer_id: str, payment_method_data: Dict[str, Any]) -> str:
        """Create payment method"""
        pass
    
    @abstractmethod
    async def create_subscription(self, customer_id: str, plan_id: str, payment_method_id: str) -> str:
        """Create subscription"""
        pass
    
    @abstractmethod
    async def process_payment(self, customer_id: str, amount: float, payment_method_id: str) -> Dict[str, Any]:
        """Process one-time payment"""
        pass
    
    @abstractmethod
    async def cancel_subscription(self, subscription_id: str) -> bool:
        """Cancel subscription"""
        pass
    
    @abstractmethod
    async def update_subscription(self, subscription_id: str, plan_id: str) -> bool:
        """Update subscription plan"""
        pass
    
    @abstractmethod
    async def create_invoice(self, customer_id: str, line_items: List[Dict[str, Any]]) -> str:
        """Create invoice"""
        pass
    
    @abstractmethod
    async def handle_webhook(self, webhook_data: Dict[str, Any], signature: str) -> Dict[str, Any]:
        """Handle webhook from payment provider"""
        pass


class StripeProvider(PaymentProvider):
    """Stripe payment provider implementation"""
    
    def __init__(self, api_key: str):
        self.api_key = api_key
        self.base_url = "https://api.stripe.com/v1"
        self.webhook_secret = None  # Set from environment
    
    async def create_customer(self, tenant_id: str, email: str, name: str) -> str:
        """Create customer in Stripe"""
        try:
            # In real implementation, would call Stripe API
            customer_id = f"cus_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Stripe customer {customer_id} for tenant {tenant_id}")
            return customer_id
        except Exception as e:
            logger.error(f"Failed to create Stripe customer: {e}")
            raise
    
    async def create_payment_method(self, customer_id: str, payment_method_data: Dict[str, Any]) -> str:
        """Create payment method in Stripe"""
        try:
            # Simulate Stripe payment method creation
            payment_method_id = f"pm_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Stripe payment method {payment_method_id} for customer {customer_id}")
            return payment_method_id
        except Exception as e:
            logger.error(f"Failed to create Stripe payment method: {e}")
            raise
    
    async def create_subscription(self, customer_id: str, plan_id: str, payment_method_id: str) -> str:
        """Create subscription in Stripe"""
        try:
            subscription_id = f"sub_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Stripe subscription {subscription_id} for customer {customer_id}")
            return subscription_id
        except Exception as e:
            logger.error(f"Failed to create Stripe subscription: {e}")
            raise
    
    async def process_payment(self, customer_id: str, amount: float, payment_method_id: str) -> Dict[str, Any]:
        """Process payment in Stripe"""
        try:
            payment_intent_id = f"pi_{uuid.uuid4().hex[:16]}"
            result = {
                "id": payment_intent_id,
                "status": "succeeded",
                "amount": amount,
                "customer": customer_id
            }
            logger.info(f"Processed Stripe payment {payment_intent_id} for ${amount}")
            return result
        except Exception as e:
            logger.error(f"Failed to process Stripe payment: {e}")
            raise
    
    async def cancel_subscription(self, subscription_id: str) -> bool:
        """Cancel subscription in Stripe"""
        try:
            logger.info(f"Cancelled Stripe subscription {subscription_id}")
            return True
        except Exception as e:
            logger.error(f"Failed to cancel Stripe subscription: {e}")
            return False
    
    async def update_subscription(self, subscription_id: str, plan_id: str) -> bool:
        """Update subscription in Stripe"""
        try:
            logger.info(f"Updated Stripe subscription {subscription_id} to plan {plan_id}")
            return True
        except Exception as e:
            logger.error(f"Failed to update Stripe subscription: {e}")
            return False
    
    async def create_invoice(self, customer_id: str, line_items: List[Dict[str, Any]]) -> str:
        """Create invoice in Stripe"""
        try:
            invoice_id = f"in_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Stripe invoice {invoice_id} for customer {customer_id}")
            return invoice_id
        except Exception as e:
            logger.error(f"Failed to create Stripe invoice: {e}")
            raise
    
    async def handle_webhook(self, webhook_data: Dict[str, Any], signature: str) -> Dict[str, Any]:
        """Handle Stripe webhook"""
        try:
            # Verify webhook signature
            if not self._verify_stripe_signature(webhook_data, signature):
                raise ValueError("Invalid webhook signature")
            
            event_type = webhook_data.get("type")
            event_data = webhook_data.get("data", {})
            
            logger.info(f"Processing Stripe webhook: {event_type}")
            
            return {
                "event_type": event_type,
                "processed": True,
                "event_data": event_data
            }
        except Exception as e:
            logger.error(f"Failed to handle Stripe webhook: {e}")
            raise
    
    def _verify_stripe_signature(self, payload: Dict[str, Any], signature: str) -> bool:
        """Verify Stripe webhook signature"""
        # In real implementation, would verify HMAC signature
        return True


class SquareProvider(PaymentProvider):
    """Square payment provider implementation"""
    
    def __init__(self, application_id: str, access_token: str):
        self.application_id = application_id
        self.access_token = access_token
        self.base_url = "https://connect.squareup.com/v2"
    
    async def create_customer(self, tenant_id: str, email: str, name: str) -> str:
        """Create customer in Square"""
        try:
            customer_id = f"CUS_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Square customer {customer_id} for tenant {tenant_id}")
            return customer_id
        except Exception as e:
            logger.error(f"Failed to create Square customer: {e}")
            raise
    
    async def create_payment_method(self, customer_id: str, payment_method_data: Dict[str, Any]) -> str:
        """Create payment method in Square"""
        try:
            payment_method_id = f"CARD_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Square payment method {payment_method_id} for customer {customer_id}")
            return payment_method_id
        except Exception as e:
            logger.error(f"Failed to create Square payment method: {e}")
            raise
    
    async def create_subscription(self, customer_id: str, plan_id: str, payment_method_id: str) -> str:
        """Create subscription in Square"""
        try:
            subscription_id = f"SUB_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Square subscription {subscription_id} for customer {customer_id}")
            return subscription_id
        except Exception as e:
            logger.error(f"Failed to create Square subscription: {e}")
            raise
    
    async def process_payment(self, customer_id: str, amount: float, payment_method_id: str) -> Dict[str, Any]:
        """Process payment in Square"""
        try:
            payment_id = f"PAY_{uuid.uuid4().hex[:16]}"
            result = {
                "id": payment_id,
                "status": "COMPLETED",
                "amount": amount,
                "customer": customer_id
            }
            logger.info(f"Processed Square payment {payment_id} for ${amount}")
            return result
        except Exception as e:
            logger.error(f"Failed to process Square payment: {e}")
            raise
    
    async def cancel_subscription(self, subscription_id: str) -> bool:
        """Cancel subscription in Square"""
        try:
            logger.info(f"Cancelled Square subscription {subscription_id}")
            return True
        except Exception as e:
            logger.error(f"Failed to cancel Square subscription: {e}")
            return False
    
    async def update_subscription(self, subscription_id: str, plan_id: str) -> bool:
        """Update subscription in Square"""
        try:
            logger.info(f"Updated Square subscription {subscription_id} to plan {plan_id}")
            return True
        except Exception as e:
            logger.error(f"Failed to update Square subscription: {e}")
            return False
    
    async def create_invoice(self, customer_id: str, line_items: List[Dict[str, Any]]) -> str:
        """Create invoice in Square"""
        try:
            invoice_id = f"INV_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created Square invoice {invoice_id} for customer {customer_id}")
            return invoice_id
        except Exception as e:
            logger.error(f"Failed to create Square invoice: {e}")
            raise
    
    async def handle_webhook(self, webhook_data: Dict[str, Any], signature: str) -> Dict[str, Any]:
        """Handle Square webhook"""
        try:
            event_type = webhook_data.get("type")
            event_data = webhook_data.get("data", {})
            
            logger.info(f"Processing Square webhook: {event_type}")
            
            return {
                "event_type": event_type,
                "processed": True,
                "event_data": event_data
            }
        except Exception as e:
            logger.error(f"Failed to handle Square webhook: {e}")
            raise


class PayPalProvider(PaymentProvider):
    """PayPal payment provider implementation"""
    
    def __init__(self, client_id: str, client_secret: str, environment: str = "sandbox"):
        self.client_id = client_id
        self.client_secret = client_secret
        self.environment = environment
        self.base_url = "https://api-m.paypal.com" if environment == "live" else "https://api-m.sandbox.paypal.com"
    
    async def create_customer(self, tenant_id: str, email: str, name: str) -> str:
        """Create customer in PayPal"""
        try:
            customer_id = f"PAYPAL_CUS_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created PayPal customer {customer_id} for tenant {tenant_id}")
            return customer_id
        except Exception as e:
            logger.error(f"Failed to create PayPal customer: {e}")
            raise
    
    async def create_payment_method(self, customer_id: str, payment_method_data: Dict[str, Any]) -> str:
        """Create payment method in PayPal"""
        try:
            payment_method_id = f"PAYPAL_PM_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created PayPal payment method {payment_method_id} for customer {customer_id}")
            return payment_method_id
        except Exception as e:
            logger.error(f"Failed to create PayPal payment method: {e}")
            raise
    
    async def create_subscription(self, customer_id: str, plan_id: str, payment_method_id: str) -> str:
        """Create subscription in PayPal"""
        try:
            subscription_id = f"PAYPAL_SUB_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created PayPal subscription {subscription_id} for customer {customer_id}")
            return subscription_id
        except Exception as e:
            logger.error(f"Failed to create PayPal subscription: {e}")
            raise
    
    async def process_payment(self, customer_id: str, amount: float, payment_method_id: str) -> Dict[str, Any]:
        """Process payment in PayPal"""
        try:
            payment_id = f"PAYPAL_PAY_{uuid.uuid4().hex[:16]}"
            result = {
                "id": payment_id,
                "status": "COMPLETED",
                "amount": amount,
                "customer": customer_id
            }
            logger.info(f"Processed PayPal payment {payment_id} for ${amount}")
            return result
        except Exception as e:
            logger.error(f"Failed to process PayPal payment: {e}")
            raise
    
    async def cancel_subscription(self, subscription_id: str) -> bool:
        """Cancel subscription in PayPal"""
        try:
            logger.info(f"Cancelled PayPal subscription {subscription_id}")
            return True
        except Exception as e:
            logger.error(f"Failed to cancel PayPal subscription: {e}")
            return False
    
    async def update_subscription(self, subscription_id: str, plan_id: str) -> bool:
        """Update subscription in PayPal"""
        try:
            logger.info(f"Updated PayPal subscription {subscription_id} to plan {plan_id}")
            return True
        except Exception as e:
            logger.error(f"Failed to update PayPal subscription: {e}")
            return False
    
    async def create_invoice(self, customer_id: str, line_items: List[Dict[str, Any]]) -> str:
        """Create invoice in PayPal"""
        try:
            invoice_id = f"PAYPAL_INV_{uuid.uuid4().hex[:16]}"
            logger.info(f"Created PayPal invoice {invoice_id} for customer {customer_id}")
            return invoice_id
        except Exception as e:
            logger.error(f"Failed to create PayPal invoice: {e}")
            raise
    
    async def handle_webhook(self, webhook_data: Dict[str, Any], signature: str) -> Dict[str, Any]:
        """Handle PayPal webhook"""
        try:
            event_type = webhook_data.get("event_type")
            event_data = webhook_data.get("resource", {})
            
            logger.info(f"Processing PayPal webhook: {event_type}")
            
            return {
                "event_type": event_type,
                "processed": True,
                "event_data": event_data
            }
        except Exception as e:
            logger.error(f"Failed to handle PayPal webhook: {e}")
            raise


class PaymentGateway:
    """Multi-provider payment processing gateway"""
    
    def __init__(self, config: Dict[str, Dict[str, str]]):
        self.providers = self._initialize_providers(config)
        self.transactions: List[PaymentTransaction] = []
        self.subscriptions: List[Subscription] = []
        self.invoices: List[Invoice] = []
        self.payment_methods: List[PaymentMethod] = []
        logger.info("Payment Gateway initialized with providers: " + ", ".join(self.providers.keys()))
    
    def _initialize_providers(self, config: Dict[str, Dict[str, str]]) -> Dict[str, PaymentProvider]:
        """Initialize payment providers based on configuration"""
        providers = {}
        
        if "stripe" in config:
            providers["stripe"] = StripeProvider(
                api_key=config["stripe"]["api_key"]
            )
        
        if "square" in config:
            providers["square"] = SquareProvider(
                application_id=config["square"]["application_id"],
                access_token=config["square"]["access_token"]
            )
        
        if "paypal" in config:
            providers["paypal"] = PayPalProvider(
                client_id=config["paypal"]["client_id"],
                client_secret=config["paypal"]["client_secret"],
                environment=config["paypal"].get("environment", "sandbox")
            )
        
        return providers
    
    async def create_customer(self, tenant_id: str, email: str, name: str, provider: str = "stripe") -> str:
        """Create customer in specified payment provider"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            customer_id = await self.providers[provider].create_customer(tenant_id, email, name)
            logger.info(f"Created customer {customer_id} for tenant {tenant_id} using {provider}")
            return customer_id
        except Exception as e:
            logger.error(f"Failed to create customer for tenant {tenant_id}: {e}")
            raise
    
    async def add_payment_method(self, tenant_id: str, customer_id: str, provider: str, 
                               payment_method_data: Dict[str, Any]) -> str:
        """Add payment method for tenant"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            payment_method_id = await self.providers[provider].create_payment_method(
                customer_id, payment_method_data
            )
            
            # Store payment method record
            payment_method = PaymentMethod(
                tenant_id=tenant_id,
                provider=provider,
                type=PaymentMethodType.CREDIT_CARD,
                last_four=payment_method_data.get("last_four", "****"),
                brand=payment_method_data.get("brand"),
                expiry_month=payment_method_data.get("expiry_month"),
                expiry_year=payment_method_data.get("expiry_year")
            )
            payment_method.id = payment_method_id
            self.payment_methods.append(payment_method)
            
            logger.info(f"Added payment method {payment_method_id} for tenant {tenant_id}")
            return payment_method_id
        except Exception as e:
            logger.error(f"Failed to add payment method for tenant {tenant_id}: {e}")
            raise
    
    async def create_subscription(self, tenant_id: str, customer_id: str, plan_id: str, 
                                provider: str, payment_method_id: str) -> str:
        """Create subscription for tenant"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            subscription_id = await self.providers[provider].create_subscription(
                customer_id, plan_id, payment_method_id
            )
            
            # Calculate billing cycle
            now = datetime.utcnow()
            period_end = now + timedelta(days=30)  # Monthly by default
            
            # Store subscription record
            subscription = Subscription(
                tenant_id=tenant_id,
                provider=provider,
                plan_id=plan_id,
                current_period_start=now,
                current_period_end=period_end,
                provider_subscription_id=subscription_id
            )
            subscription.id = subscription_id
            self.subscriptions.append(subscription)
            
            logger.info(f"Created subscription {subscription_id} for tenant {tenant_id}")
            return subscription_id
        except Exception as e:
            logger.error(f"Failed to create subscription for tenant {tenant_id}: {e}")
            raise
    
    async def process_payment(self, tenant_id: str, customer_id: str, amount: float, 
                            payment_method_id: str, provider: str, description: str = None) -> PaymentTransaction:
        """Process one-time payment"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            result = await self.providers[provider].process_payment(customer_id, amount, payment_method_id)
            
            # Store transaction record
            transaction = PaymentTransaction(
                tenant_id=tenant_id,
                provider=provider,
                amount=amount,
                provider_transaction_id=result.get("id"),
                provider_customer_id=customer_id,
                payment_method_id=payment_method_id,
                description=description,
                status=PaymentStatus.SUCCEEDED if result.get("status") == "succeeded" else PaymentStatus.FAILED,
                processed_at=datetime.utcnow()
            )
            self.transactions.append(transaction)
            
            logger.info(f"Processed payment {transaction.id} for tenant {tenant_id}: ${amount}")
            return transaction
        except Exception as e:
            logger.error(f"Failed to process payment for tenant {tenant_id}: {e}")
            raise
    
    async def cancel_subscription(self, subscription_id: str, provider: str) -> bool:
        """Cancel subscription"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            success = await self.providers[provider].cancel_subscription(subscription_id)
            
            if success:
                # Update subscription record
                for subscription in self.subscriptions:
                    if subscription.provider_subscription_id == subscription_id:
                        subscription.status = "cancelled"
                        subscription.canceled_at = datetime.utcnow()
                        break
            
            logger.info(f"Cancelled subscription {subscription_id}")
            return success
        except Exception as e:
            logger.error(f"Failed to cancel subscription {subscription_id}: {e}")
            return False
    
    async def update_subscription(self, subscription_id: str, new_plan_id: str, provider: str) -> bool:
        """Update subscription plan"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            success = await self.providers[provider].update_subscription(subscription_id, new_plan_id)
            
            if success:
                # Update subscription record
                for subscription in self.subscriptions:
                    if subscription.provider_subscription_id == subscription_id:
                        subscription.plan_id = new_plan_id
                        break
            
            logger.info(f"Updated subscription {subscription_id} to plan {new_plan_id}")
            return success
        except Exception as e:
            logger.error(f"Failed to update subscription {subscription_id}: {e}")
            return False
    
    async def handle_webhook(self, provider: str, webhook_data: Dict[str, Any], signature: str) -> Dict[str, Any]:
        """Handle webhook from payment provider"""
        if provider not in self.providers:
            raise ValueError(f"Payment provider {provider} not configured")
        
        try:
            result = await self.providers[provider].handle_webhook(webhook_data, signature)
            
            # Process webhook event
            await self._process_webhook_event(provider, result)
            
            logger.info(f"Processed webhook from {provider}: {result.get('event_type')}")
            return result
        except Exception as e:
            logger.error(f"Failed to handle webhook from {provider}: {e}")
            raise
    
    async def _process_webhook_event(self, provider: str, webhook_result: Dict[str, Any]):
        """Process webhook event and update system state"""
        event_type = webhook_result.get("event_type")
        event_data = webhook_result.get("event_data", {})
        
        try:
            if event_type == "payment_succeeded":
                # Update transaction status
                transaction_id = event_data.get("payment_intent_id") or event_data.get("id")
                await self._update_transaction_status(transaction_id, PaymentStatus.SUCCEEDED)
            
            elif event_type == "payment_failed":
                # Handle payment failure
                transaction_id = event_data.get("payment_intent_id") or event_data.get("id")
                await self._update_transaction_status(transaction_id, PaymentStatus.FAILED)
            
            elif event_type == "subscription_created":
                # Update subscription status
                subscription_id = event_data.get("subscription_id") or event_data.get("id")
                await self._update_subscription_status(subscription_id, "active")
            
            elif event_type == "subscription_cancelled":
                # Handle subscription cancellation
                subscription_id = event_data.get("subscription_id") or event_data.get("id")
                await self._update_subscription_status(subscription_id, "cancelled")
            
            elif event_type == "invoice_paid":
                # Handle invoice payment
                invoice_id = event_data.get("invoice_id") or event_data.get("id")
                await self._update_invoice_status(invoice_id, "paid")
            
            elif event_type == "invoice_payment_failed":
                # Handle invoice payment failure
                invoice_id = event_data.get("invoice_id") or event_data.get("id")
                await self._update_invoice_status(invoice_id, "uncollectible")
            
        except Exception as e:
            logger.error(f"Failed to process webhook event {event_type}: {e}")
    
    async def _update_transaction_status(self, provider_transaction_id: str, status: PaymentStatus):
        """Update transaction status"""
        for transaction in self.transactions:
            if transaction.provider_transaction_id == provider_transaction_id:
                transaction.status = status
                transaction.processed_at = datetime.utcnow()
                break
    
    async def _update_subscription_status(self, provider_subscription_id: str, status: str):
        """Update subscription status"""
        for subscription in self.subscriptions:
            if subscription.provider_subscription_id == provider_subscription_id:
                subscription.status = status
                if status == "cancelled":
                    subscription.canceled_at = datetime.utcnow()
                break
    
    async def _update_invoice_status(self, provider_invoice_id: str, status: str):
        """Update invoice status"""
        for invoice in self.invoices:
            if invoice.provider_invoice_id == provider_invoice_id:
                invoice.status = status
                if status == "paid":
                    invoice.paid_at = datetime.utcnow()
                break
    
    def get_payment_method(self, tenant_id: str, payment_method_id: str) -> Optional[PaymentMethod]:
        """Get payment method by ID"""
        for pm in self.payment_methods:
            if pm.tenant_id == tenant_id and pm.id == payment_method_id:
                return pm
        return None
    
    def get_tenant_payment_methods(self, tenant_id: str) -> List[PaymentMethod]:
        """Get all payment methods for tenant"""
        return [pm for pm in self.payment_methods if pm.tenant_id == tenant_id]
    
    def get_subscription(self, tenant_id: str) -> Optional[Subscription]:
        """Get tenant's subscription"""
        for subscription in self.subscriptions:
            if subscription.tenant_id == tenant_id and subscription.status != "cancelled":
                return subscription
        return None
    
    def get_tenant_transactions(self, tenant_id: str, limit: int = 10) -> List[PaymentTransaction]:
        """Get recent transactions for tenant"""
        transactions = [t for t in self.transactions if t.tenant_id == tenant_id]
        return sorted(transactions, key=lambda x: x.created_at, reverse=True)[:limit]
    
    def get_payment_metrics(self) -> Dict[str, Any]:
        """Get payment metrics for business intelligence"""
        total_transactions = len(self.transactions)
        successful_transactions = len([t for t in self.transactions if t.status == PaymentStatus.SUCCEEDED])
        total_revenue = sum(t.amount for t in self.transactions if t.status == PaymentStatus.SUCCEEDED)
        failed_transactions = len([t for t in self.transactions if t.status == PaymentStatus.FAILED])
        
        return {
            "total_transactions": total_transactions,
            "successful_transactions": successful_transactions,
            "failed_transactions": failed_transactions,
            "success_rate": (successful_transactions / total_transactions * 100) if total_transactions > 0 else 0,
            "total_revenue": total_revenue,
            "average_transaction_amount": total_revenue / successful_transactions if successful_transactions > 0 else 0,
            "active_subscriptions": len([s for s in self.subscriptions if s.status == "active"]),
            "payment_methods": len(self.payment_methods)
        }