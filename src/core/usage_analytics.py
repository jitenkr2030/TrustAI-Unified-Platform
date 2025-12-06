"""
TrustAI Usage Analytics System
Advanced analytics and reporting for SaaS platform

Author: MiniMax Agent
Date: 2025-12-06
"""

from enum import Enum
from typing import Dict, List, Optional, Any, Tuple
from datetime import datetime, timedelta
from pydantic import BaseModel, Field
import asyncio
import statistics
import logging

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)


class MetricType(Enum):
    """Types of metrics tracked"""
    API_CALLS = "api_calls"
    STORAGE_USAGE = "storage_usage"
    COMPUTE_USAGE = "compute_usage"
    REVENUE = "revenue"
    ERRORS = "errors"
    LATENCY = "latency"
    CUSTOMER_ACTIVITY = "customer_activity"


class TimeGranularity(Enum):
    """Time granularity for analytics"""
    HOURLY = "hourly"
    DAILY = "daily"
    WEEKLY = "weekly"
    MONTHLY = "monthly"
    QUARTERLY = "quarterly"


class TrendDirection(Enum):
    """Direction of trend analysis"""
    INCREASING = "increasing"
    DECREASING = "decreasing"
    STABLE = "stable"
    VOLATILE = "volatile"


class UsageMetric(BaseModel):
    """Individual usage metric record"""
    tenant_id: str
    metric_type: MetricType
    value: float
    timestamp: datetime
    period: str  # e.g., "2025-12-06"
    metadata: Dict[str, Any] = Field(default_factory=dict)


class AnalyticsPeriod(BaseModel):
    """Analytics period specification"""
    start_date: datetime
    end_date: datetime
    granularity: TimeGranularity = TimeGranularity.DAILY


class CostBreakdown(BaseModel):
    """Cost breakdown by category"""
    subscription_cost: float = 0.0
    api_call_costs: float = 0.0
    storage_costs: float = 0.0
    compute_costs: float = 0.0
    overage_costs: float = 0.0
    custom_model_costs: float = 0.0
    total_cost: float = 0.0


class UsageTrend(BaseModel):
    """Usage trend analysis"""
    metric_type: MetricType
    direction: TrendDirection
    change_percentage: float
    trend_score: float  # 0-100 confidence score
    forecast: List[float]  # Predicted values
    seasonality: Optional[Dict[str, float]] = None


class OptimizationRecommendation(BaseModel):
    """Usage optimization recommendation"""
    category: str
    title: str
    description: str
    potential_savings: float
    impact_level: str  # low, medium, high
    action_items: List[str]


class UsageAnalytics:
    """Real-time usage tracking and analytics"""
    
    def __init__(self):
        self.metrics_store: List[UsageMetric] = []
        self.tenant_metrics: Dict[str, List[UsageMetric]] = {}
        self.cost_rates = {
            MetricType.API_CALLS: 0.01,
            MetricType.STORAGE_USAGE: 0.10,
            MetricType.COMPUTE_USAGE: 0.05,
            MetricType.REVENUE: 1.0,
            MetricType.ERRORS: 0.0,
            MetricType.LATENCY: 0.0,
            MetricType.CUSTOMER_ACTIVITY: 0.0
        }
        logger.info("Usage Analytics system initialized")
    
    async def record_metric(self, tenant_id: str, metric_type: MetricType, value: float, 
                          metadata: Dict[str, Any] = None):
        """Record a usage metric"""
        try:
            metric = UsageMetric(
                tenant_id=tenant_id,
                metric_type=metric_type,
                value=value,
                timestamp=datetime.utcnow(),
                period=datetime.utcnow().strftime("%Y-%m-%d"),
                metadata=metadata or {}
            )
            
            # Store metric
            self.metrics_store.append(metric)
            
            if tenant_id not in self.tenant_metrics:
                self.tenant_metrics[tenant_id] = []
            
            self.tenant_metrics[tenant_id].append(metric)
            
            logger.debug(f"Recorded metric: {tenant_id} {metric_type.value} = {value}")
            
        except Exception as e:
            logger.error(f"Failed to record metric for {tenant_id}: {e}")
    
    async def get_usage_summary(self, tenant_id: str, period: str = "current") -> Dict[str, Any]:
        """Get usage summary for tenant"""
        try:
            if tenant_id not in self.tenant_metrics:
                return {"error": "No usage data found"}
            
            metrics = self.tenant_metrics[tenant_id]
            
            # Filter by period if specified
            if period != "all":
                cutoff_date = self._get_period_cutoff(period)
                metrics = [m for m in metrics if m.timestamp >= cutoff_date]
            
            # Aggregate by metric type
            usage_by_type = {}
            for metric in metrics:
                metric_type = metric.metric_type.value
                if metric_type not in usage_by_type:
                    usage_by_type[metric_type] = []
                usage_by_type[metric_type].append(metric.value)
            
            # Calculate aggregates
            summary = {
                "tenant_id": tenant_id,
                "period": period,
                "total_metrics": len(metrics),
                "usage_by_type": {},
                "aggregates": {}
            }
            
            for metric_type, values in usage_by_type.items():
                if values:
                    summary["usage_by_type"][metric_type] = {
                        "total": sum(values),
                        "average": statistics.mean(values),
                        "median": statistics.median(values),
                        "max": max(values),
                        "min": min(values),
                        "count": len(values)
                    }
                    
                    # Store in aggregates for backward compatibility
                    summary["aggregates"][metric_type] = sum(values)
            
            return summary
            
        except Exception as e:
            logger.error(f"Failed to get usage summary for {tenant_id}: {e}")
            return {"error": str(e)}
    
    async def get_detailed_analytics(self, tenant_id: str, period: str = "current", 
                                   granularity: str = "daily") -> Dict[str, Any]:
        """Get detailed analytics with time series data"""
        try:
            if tenant_id not in self.tenant_metrics:
                return {"error": "No usage data found"}
            
            metrics = self.tenant_metrics[tenant_id]
            
            # Filter by period
            cutoff_date = self._get_period_cutoff(period)
            metrics = [m for m in metrics if m.timestamp >= cutoff_date]
            
            # Group by time periods
            time_series = self._create_time_series(metrics, granularity)
            
            # Calculate trends
            trends = await self._calculate_trends(metrics)
            
            # Calculate correlations
            correlations = await self._calculate_correlations(metrics)
            
            # Generate insights
            insights = await self._generate_insights(metrics)
            
            return {
                "tenant_id": tenant_id,
                "period": period,
                "granularity": granularity,
                "time_series": time_series,
                "trends": trends,
                "correlations": correlations,
                "insights": insights,
                "generated_at": datetime.utcnow().isoformat()
            }
            
        except Exception as e:
            logger.error(f"Failed to get detailed analytics for {tenant_id}: {e}")
            return {"error": str(e)}
    
    def _get_period_cutoff(self, period: str) -> datetime:
        """Get cutoff date for period"""
        now = datetime.utcnow()
        
        if period == "current":
            return now - timedelta(days=30)
        elif period == "last":
            return now - timedelta(days=60)
        elif period == "month":
            return now - timedelta(days=30)
        elif period == "quarter":
            return now - timedelta(days=90)
        elif period == "year":
            return now - timedelta(days=365)
        else:
            return now - timedelta(days=30)  # Default to 30 days
    
    def _create_time_series(self, metrics: List[UsageMetric], granularity: str) -> Dict[str, Any]:
        """Create time series data grouped by granularity"""
        time_buckets = {}
        
        for metric in metrics:
            # Determine bucket key based on granularity
            if granularity == "hourly":
                bucket_key = metric.timestamp.strftime("%Y-%m-%d %H:00")
            elif granularity == "daily":
                bucket_key = metric.timestamp.strftime("%Y-%m-%d")
            elif granularity == "weekly":
                # ISO week
                bucket_key = f"{metric.timestamp.year}-W{metric.timestamp.isocalendar()[1]}"
            elif granularity == "monthly":
                bucket_key = metric.timestamp.strftime("%Y-%m")
            else:
                bucket_key = metric.timestamp.strftime("%Y-%m-%d")
            
            # Initialize bucket if not exists
            if bucket_key not in time_buckets:
                time_buckets[bucket_key] = {}
            
            # Add metric to bucket
            metric_type = metric.metric_type.value
            if metric_type not in time_buckets[bucket_key]:
                time_buckets[bucket_key][metric_type] = []
            
            time_buckets[bucket_key][metric_type].append(metric.value)
        
        # Convert to final format
        time_series = {}
        for bucket, metrics_in_bucket in time_buckets.items():
            time_series[bucket] = {}
            for metric_type, values in metrics_in_bucket.items():
                if values:
                    time_series[bucket][metric_type] = {
                        "sum": sum(values),
                        "average": statistics.mean(values),
                        "count": len(values),
                        "min": min(values),
                        "max": max(values)
                    }
        
        return {
            "data": time_series,
            "buckets": list(time_buckets.keys()),
            "granularity": granularity
        }
    
    async def _calculate_trends(self, metrics: List[UsageMetric]) -> List[UsageTrend]:
        """Calculate trends for each metric type"""
        trends = []
        
        # Group metrics by type
        metrics_by_type = {}
        for metric in metrics:
            if metric.metric_type not in metrics_by_type:
                metrics_by_type[metric.metric_type] = []
            metrics_by_type[metric.metric_type].append(metric)
        
        for metric_type, type_metrics in metrics_by_type.items():
            if len(type_metrics) < 2:
                continue
            
            # Sort by timestamp
            type_metrics.sort(key=lambda x: x.timestamp)
            
            # Get values for trend analysis
            values = [m.value for m in type_metrics]
            
            # Calculate trend direction
            if len(values) >= 10:
                # Use linear regression for more accurate trend
                recent_values = values[-10:]
                early_values = values[:10]
                
                recent_avg = statistics.mean(recent_values)
                early_avg = statistics.mean(early_values)
                
                if recent_avg > early_avg * 1.1:
                    direction = TrendDirection.INCREASING
                    change_pct = ((recent_avg - early_avg) / early_avg) * 100
                elif recent_avg < early_avg * 0.9:
                    direction = TrendDirection.DECREASING
                    change_pct = ((early_avg - recent_avg) / early_avg) * 100
                else:
                    direction = TrendDirection.STABLE
                    change_pct = 0
            else:
                # Simple trend calculation
                if len(values) >= 2:
                    if values[-1] > values[0]:
                        direction = TrendDirection.INCREASING
                        change_pct = ((values[-1] - values[0]) / values[0]) * 100
                    elif values[-1] < values[0]:
                        direction = TrendDirection.DECREASING
                        change_pct = ((values[0] - values[-1]) / values[0]) * 100
                    else:
                        direction = TrendDirection.STABLE
                        change_pct = 0
                else:
                    direction = TrendDirection.STABLE
                    change_pct = 0
            
            # Calculate trend score based on consistency
            if len(values) > 2:
                std_dev = statistics.stdev(values)
                mean_val = statistics.mean(values)
                if mean_val > 0:
                    coefficient_of_variation = std_dev / mean_val
                    trend_score = max(0, 100 - (coefficient_of_variation * 100))
                else:
                    trend_score = 50
            else:
                trend_score = 50
            
            # Generate simple forecast
            forecast = self._generate_forecast(values, periods=7)
            
            trend = UsageTrend(
                metric_type=metric_type,
                direction=direction,
                change_percentage=change_pct,
                trend_score=trend_score,
                forecast=forecast
            )
            trends.append(trend)
        
        return trends
    
    def _generate_forecast(self, values: List[float], periods: int = 7) -> List[float]:
        """Generate simple forecast using moving average"""
        if len(values) < 3:
            return [values[-1]] * periods
        
        # Use exponential smoothing for forecast
        alpha = 0.3  # Smoothing factor
        forecast = []
        last_value = values[-1]
        
        for _ in range(periods):
            # Simple exponential smoothing
            if len(values) >= 2:
                smoothed = alpha * values[-1] + (1 - alpha) * last_value
            else:
                smoothed = last_value
            
            forecast.append(smoothed)
            last_value = smoothed
        
        return forecast
    
    async def _calculate_correlations(self, metrics: List[UsageMetric]) -> Dict[str, float]:
        """Calculate correlations between different metric types"""
        # Group metrics by timestamp to create paired observations
        observations = {}
        
        for metric in metrics:
            timestamp_key = metric.timestamp.strftime("%Y-%m-%d %H")
            if timestamp_key not in observations:
                observations[timestamp_key] = {}
            
            observations[timestamp_key][metric.metric_type.value] = metric.value
        
        # Calculate correlations between metric pairs
        correlations = {}
        metric_types = set(m.metric_type.value for m in metrics)
        
        for type1 in metric_types:
            for type2 in metric_types:
                if type1 >= type2:  # Avoid duplicates
                    continue
                
                # Get paired values
                paired_values = []
                for timestamp, obs in observations.items():
                    if type1 in obs and type2 in obs:
                        paired_values.append((obs[type1], obs[type2]))
                
                if len(paired_values) >= 3:
                    # Calculate Pearson correlation coefficient
                    values1 = [p[0] for p in paired_values]
                    values2 = [p[1] for p in paired_values]
                    
                    correlation = self._pearson_correlation(values1, values2)
                    correlations[f"{type1}_vs_{type2}"] = correlation
        
        return correlations
    
    def _pearson_correlation(self, x: List[float], y: List[float]) -> float:
        """Calculate Pearson correlation coefficient"""
        if len(x) != len(y) or len(x) < 2:
            return 0.0
        
        n = len(x)
        sum_x = sum(x)
        sum_y = sum(y)
        sum_x2 = sum(xi * xi for xi in x)
        sum_y2 = sum(yi * yi for yi in y)
        sum_xy = sum(xi * yi for xi, yi in zip(x, y))
        
        numerator = n * sum_xy - sum_x * sum_y
        denominator = ((n * sum_x2 - sum_x * sum_x) * (n * sum_y2 - sum_y * sum_y)) ** 0.5
        
        if denominator == 0:
            return 0.0
        
        return numerator / denominator
    
    async def _generate_insights(self, metrics: List[UsageMetric]) -> List[Dict[str, Any]]:
        """Generate insights from usage data"""
        insights = []
        
        if not metrics:
            return insights
        
        # Group metrics by type
        metrics_by_type = {}
        for metric in metrics:
            if metric.metric_type not in metrics_by_type:
                metrics_by_type[metric.metric_type] = []
            metrics_by_type[metric.metric_type].append(metric)
        
        # Analyze each metric type
        for metric_type, type_metrics in metrics_by_type.items():
            if len(type_metrics) < 2:
                continue
            
            values = [m.value for m in type_metrics]
            avg_value = statistics.mean(values)
            max_value = max(values)
            min_value = min(values)
            
            # Peak usage insight
            if max_value > avg_value * 2:
                insights.append({
                    "type": "peak_usage",
                    "metric": metric_type.value,
                    "title": f"High {metric_type.value.replace('_', ' ').title()} Detected",
                    "description": f"Peak usage of {max_value} is {max_value/avg_value:.1f}x the average ({avg_value:.1f})",
                    "priority": "medium"
                })
            
            # Low usage insight
            if avg_value < min_value * 1.5:
                insights.append({
                    "type": "low_usage",
                    "metric": metric_type.value,
                    "title": f"Low {metric_type.value.replace('_', ' ').title()} Usage",
                    "description": f"Average usage of {avg_value:.1f} is close to minimum ({min_value:.1f})",
                    "priority": "low"
                })
            
            # Growth trend insight
            if len(values) >= 7:
                recent_avg = statistics.mean(values[-7:])
                earlier_avg = statistics.mean(values[:7])
                
                if recent_avg > earlier_avg * 1.2:
                    insights.append({
                        "type": "growth",
                        "metric": metric_type.value,
                        "title": f"{metric_type.value.replace('_', ' ').title()} Growing",
                        "description": f"Recent usage is {recent_avg/earlier_avg:.1f}x higher than earlier period",
                        "priority": "high"
                    })
        
        # Cross-metric insights
        if len(metrics_by_type) >= 2:
            api_calls = metrics_by_type.get(MetricType.API_CALLS, [])
            errors = metrics_by_type.get(MetricType.ERRORS, [])
            
            if api_calls and errors:
                if len(errors) > len(api_calls) * 0.1:  # More than 10% error rate
                    insights.append({
                        "type": "high_error_rate",
                        "title": "High Error Rate Detected",
                        "description": "Error rate exceeds 10% of API calls",
                        "priority": "high"
                    })
        
        return insights
    
    async def get_cost_breakdown(self, tenant_id: str, period: str = "current") -> CostBreakdown:
        """Get detailed cost breakdown for tenant"""
        try:
            if tenant_id not in self.tenant_metrics:
                return CostBreakdown()
            
            metrics = self.tenant_metrics[tenant_id]
            
            # Filter by period
            cutoff_date = self._get_period_cutoff(period)
            metrics = [m for m in metrics if m.timestamp >= cutoff_date]
            
            # Calculate costs by metric type
            costs = CostBreakdown()
            
            for metric in metrics:
                rate = self.cost_rates.get(metric.metric_type, 0.0)
                cost = metric.value * rate
                
                if metric.metric_type == MetricType.API_CALLS:
                    costs.api_call_costs += cost
                elif metric.metric_type == MetricType.STORAGE_USAGE:
                    costs.storage_costs += cost
                elif metric.metric_type == MetricType.COMPUTE_USAGE:
                    costs.compute_costs += cost
                elif metric.metric_type == MetricType.REVENUE:
                    costs.subscription_cost += cost
            
            # Calculate overage costs (simplified)
            costs.overage_costs = max(0, costs.api_call_costs - 100)  # Assuming base included
            
            # Calculate total
            costs.total_cost = (costs.subscription_cost + costs.api_call_costs + 
                              costs.storage_costs + costs.compute_costs + 
                              costs.overage_costs + costs.custom_model_costs)
            
            return costs
            
        except Exception as e:
            logger.error(f"Failed to get cost breakdown for {tenant_id}: {e}")
            return CostBreakdown()
    
    async def get_usage_trends(self, tenant_id: str, period: str = "current") -> Dict[str, Any]:
        """Get usage trends and forecasting"""
        try:
            if tenant_id not in self.tenant_metrics:
                return {"error": "No usage data found"}
            
            metrics = self.tenant_metrics[tenant_id]
            
            # Filter by period
            cutoff_date = self._get_period_cutoff(period)
            metrics = [m for m in metrics if m.timestamp >= cutoff_date]
            
            # Calculate trends
            trends = await self._calculate_trends(metrics)
            
            # Create forecast summary
            forecast_summary = {}
            for trend in trends:
                forecast_summary[trend.metric_type.value] = {
                    "direction": trend.direction.value,
                    "change_percentage": trend.change_percentage,
                    "trend_score": trend.trend_score,
                    "forecast": trend.forecast
                }
            
            return {
                "tenant_id": tenant_id,
                "period": period,
                "trends": forecast_summary,
                "generated_at": datetime.utcnow().isoformat()
            }
            
        except Exception as e:
            logger.error(f"Failed to get usage trends for {tenant_id}: {e}")
            return {"error": str(e)}
    
    async def get_optimization_recommendations(self, tenant_id: str) -> List[OptimizationRecommendation]:
        """Get usage optimization recommendations"""
        try:
            recommendations = []
            
            if tenant_id not in self.tenant_metrics:
                return recommendations
            
            metrics = self.tenant_metrics[tenant_id]
            
            # Group metrics by type
            metrics_by_type = {}
            for metric in metrics:
                if metric.metric_type not in metrics_by_type:
                    metrics_by_type[metric.metric_type] = []
                metrics_by_type[metric.metric_type].append(metric)
            
            # API calls recommendations
            if MetricType.API_CALLS in metrics_by_type:
                api_metrics = metrics_by_type[MetricType.API_CALLS]
                total_api_calls = sum(m.value for m in api_metrics)
                
                if total_api_calls > 50000:
                    recommendations.append(OptimizationRecommendation(
                        category="API Usage",
                        title="Consider API Optimization",
                        description="High API usage detected. Consider implementing caching or optimizing API calls.",
                        potential_savings=total_api_calls * 0.005,  # 50% savings estimate
                        impact_level="high",
                        action_items=[
                            "Implement response caching",
                            "Review API call patterns",
                            "Consider batch operations"
                        ]
                    ))
            
            # Storage recommendations
            if MetricType.STORAGE_USAGE in metrics_by_type:
                storage_metrics = metrics_by_type[MetricType.STORAGE_USAGE]
                total_storage = sum(m.value for m in storage_metrics)
                
                if total_storage > 1000:  # 1TB
                    recommendations.append(OptimizationRecommendation(
                        category="Storage",
                        title="Storage Optimization Opportunity",
                        description="High storage usage detected. Consider data archiving or compression.",
                        potential_savings=total_storage * 0.05,  # 5% savings estimate
                        impact_level="medium",
                        action_items=[
                            "Implement data archival",
                            "Enable compression",
                            "Review data retention policies"
                        ]
                    ))
            
            # Error rate recommendations
            if MetricType.ERRORS in metrics_by_type and MetricType.API_CALLS in metrics_by_type:
                error_metrics = metrics_by_type[MetricType.ERRORS]
                api_metrics = metrics_by_type[MetricType.API_CALLS]
                
                total_errors = sum(m.value for m in error_metrics)
                total_api_calls = sum(m.value for m in api_metrics)
                
                if total_api_calls > 0:
                    error_rate = total_errors / total_api_calls
                    
                    if error_rate > 0.05:  # 5% error rate
                        recommendations.append(OptimizationRecommendation(
                            category="Reliability",
                            title="High Error Rate Detected",
                            description=f"Error rate of {error_rate:.1%} exceeds acceptable thresholds.",
                            potential_savings=total_api_calls * 0.02,  # 2% efficiency gain
                            impact_level="high",
                            action_items=[
                                "Review error logs",
                                "Implement retry logic",
                                "Add input validation",
                                "Update error handling"
                            ]
                        ))
            
            # Performance recommendations
            if MetricType.LATENCY in metrics_by_type:
                latency_metrics = metrics_by_type[MetricType.LATENCY]
                avg_latency = statistics.mean(m.value for m in latency_metrics)
                
                if avg_latency > 1000:  # 1 second
                    recommendations.append(OptimizationRecommendation(
                        category="Performance",
                        title="High Latency Detected",
                        description=f"Average latency of {avg_latency:.0f}ms is above optimal range.",
                        potential_savings=avg_latency * 0.1,
                        impact_level="medium",
                        action_items=[
                            "Optimize database queries",
                            "Implement CDN",
                            "Add caching layers",
                            "Review infrastructure"
                        ]
                    ))
            
            return recommendations
            
        except Exception as e:
            logger.error(f"Failed to get optimization recommendations for {tenant_id}: {e}")
            return []
    
    async def get_tenant_health_score(self, tenant_id: str) -> Dict[str, Any]:
        """Calculate overall tenant health score"""
        try:
            if tenant_id not in self.tenant_metrics:
                return {"health_score": 0, "status": "no_data"}
            
            metrics = self.tenant_metrics[tenant_id]
            
            if not metrics:
                return {"health_score": 0, "status": "no_data"}
            
            # Calculate different health metrics
            scores = {}
            
            # Usage health (0-100)
            api_calls = [m for m in metrics if m.metric_type == MetricType.API_CALLS]
            if api_calls:
                avg_api_calls = statistics.mean(m.value for m in api_calls)
                # Score based on usage pattern (higher usage = better engagement)
                scores["usage"] = min(100, max(0, avg_api_calls / 100))
            else:
                scores["usage"] = 50
            
            # Error health (0-100, inverse)
            errors = [m for m in metrics if m.metric_type == MetricType.ERRORS]
            if errors:
                error_rate = statistics.mean(m.value for m in errors)
                scores["reliability"] = max(0, 100 - (error_rate * 10))
            else:
                scores["reliability"] = 100
            
            # Performance health (0-100)
            latency = [m for m in metrics if m.metric_type == MetricType.LATENCY]
            if latency:
                avg_latency = statistics.mean(m.value for m in latency)
                scores["performance"] = max(0, 100 - (avg_latency / 100))
            else:
                scores["performance"] = 80
            
            # Activity health (0-100)
            activity = [m for m in metrics if m.metric_type == MetricType.CUSTOMER_ACTIVITY]
            if activity:
                avg_activity = statistics.mean(m.value for m in activity)
                scores["activity"] = min(100, avg_activity)
            else:
                scores["activity"] = 30
            
            # Calculate overall health score
            overall_score = statistics.mean(list(scores.values()))
            
            # Determine status
            if overall_score >= 80:
                status = "excellent"
            elif overall_score >= 60:
                status = "good"
            elif overall_score >= 40:
                status = "fair"
            elif overall_score >= 20:
                status = "poor"
            else:
                status = "critical"
            
            return {
                "health_score": round(overall_score, 1),
                "status": status,
                "component_scores": scores,
                "last_updated": datetime.utcnow().isoformat()
            }
            
        except Exception as e:
            logger.error(f"Failed to calculate health score for {tenant_id}: {e}")
            return {"health_score": 0, "status": "error"}
    
    def get_analytics_summary(self) -> Dict[str, Any]:
        """Get platform-wide analytics summary"""
        try:
            total_metrics = len(self.metrics_store)
            total_tenants = len(self.tenant_metrics)
            
            # Calculate totals by metric type
            totals_by_type = {}
            for metric in self.metrics_store:
                metric_type = metric.metric_type.value
                if metric_type not in totals_by_type:
                    totals_by_type[metric_type] = 0
                totals_by_type[metric_type] += metric.value
            
            # Calculate recent activity (last 24 hours)
            cutoff_24h = datetime.utcnow() - timedelta(hours=24)
            recent_metrics = [m for m in self.metrics_store if m.timestamp >= cutoff_24h]
            
            return {
                "total_metrics_recorded": total_metrics,
                "total_active_tenants": total_tenants,
                "totals_by_metric_type": totals_by_type,
                "recent_activity_24h": len(recent_metrics),
                "generated_at": datetime.utcnow().isoformat()
            }
            
        except Exception as e:
            logger.error(f"Failed to get analytics summary: {e}")
            return {"error": str(e)}