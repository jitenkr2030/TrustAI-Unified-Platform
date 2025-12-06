#!/bin/bash

# TrustAI Fusio Integration Verification Script
# Tests the integration after deployment

set -e

echo "🔍 TrustAI Fusio Integration Verification"
echo "========================================"

FUSIO_URL="http://localhost:8080"
BACKEND_URL="http://localhost:8080/backend"
DEV_PORTAL_URL="http://localhost:8080/developer"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

# Function to check HTTP endpoint
check_endpoint() {
    local name=$1
    local url=$2
    local expected_status=${3:-200}
    
    echo -n "Testing $name... "
    
    status=$(curl -s -o /dev/null -w "%{http_code}" --max-time 10 "$url" 2>/dev/null || echo "000")
    
    if [ "$status" = "$expected_status" ]; then
        echo -e "${GREEN}✅ PASS${NC} (HTTP $status)"
        return 0
    else
        echo -e "${RED}❌ FAIL${NC} (HTTP $status, expected $expected_status)"
        return 1
    fi
}

# Function to test API endpoint with authentication
test_api() {
    local name=$1
    local endpoint=$2
    local method=${3:-GET}
    local data=${4:-""}
    
    echo -n "Testing API: $name... "
    
    if [ "$method" = "GET" ]; then
        response=$(curl -s -w "\n%{http_code}" --max-time 15 "$FUSIO_URL$endpoint" 2>/dev/null || echo "000")
    else
        response=$(curl -s -w "\n%{http_code}" -X "$method" \
            -H "Content-Type: application/json" \
            -H "Authorization: Bearer test_key" \
            -H "X-Tenant-ID: test_tenant" \
            -d "$data" \
            "$FUSIO_URL$endpoint" 2>/dev/null || echo "000")
    fi
    
    status=$(echo "$response" | tail -n1)
    
    if [ "$status" != "000" ] && [ "$status" != "401" ] && [ "$status" != "404" ]; then
        echo -e "${GREEN}✅ PASS${NC} (HTTP $status)"
        return 0
    else
        echo -e "${YELLOW}⚠️  WARN${NC} (HTTP $status - may need authentication)"
        return 1
    fi
}

# Test basic connectivity
echo ""
echo "🌐 Basic Connectivity Tests"
echo "----------------------------"

check_endpoint "Fusio Health" "$FUSIO_URL/health"
check_endpoint "Fusio API" "$FUSIO_URL/"
check_endpoint "Backend Admin" "$BACKEND_URL"
check_endpoint "Developer Portal" "$DEV_PORTAL_URL"

# Test API endpoints
echo ""
echo "🔌 API Endpoint Tests"
echo "----------------------"

test_api "Healthcare Capabilities" "/healthcare/" "GET"
test_api "Financial Capabilities" "/financial/" "GET"
test_api "Tenant Management" "/tenant/" "POST" '{"tenant_name":"Test","industry_type":"healthcare","contact_email":"test@test.com"}'
test_api "Billing Info" "/billing/" "GET"
test_api "Compliance Status" "/compliance/" "GET"

# Test database connectivity
echo ""
echo "💾 Database Tests"
echo "-----------------"

echo -n "Testing MySQL connectivity... "
if docker exec trustai-mysql-fusio mysqladmin ping -h localhost --silent 2>/dev/null; then
    echo -e "${GREEN}✅ PASS${NC}"
else
    echo -e "${RED}❌ FAIL${NC}"
fi

echo -n "Testing TrustAI database schema... "
if docker exec trustai-mysql-fusio mysql -u trustai_user -ptrustai_password trustai_fusio -e "SHOW TABLES;" 2>/dev/null | grep -q "trustai_tenants"; then
    echo -e "${GREEN}✅ PASS${NC}"
else
    echo -e "${RED}❌ FAIL${NC}"
fi

# Test Redis connectivity
echo ""
echo "⚡ Cache Tests"
echo "-------------"

echo -n "Testing Redis connectivity... "
if docker exec trustai-redis-fusio redis-cli -a trustai_redis_password ping 2>/dev/null | grep -q "PONG"; then
    echo -e "${GREEN}✅ PASS${NC}"
else
    echo -e "${RED}❌ FAIL${NC}"
fi

# Test service logs
echo ""
echo "📋 Service Status Check"
echo "-----------------------"

services=("trustai-fusio" "trustai-mysql-fusio" "trustai-redis-fusio" "trustai-nginx-fusio")

for service in "${services[@]}"; do
    echo -n "Checking $service... "
    if docker ps --filter "name=$service" --filter "status=running" | grep -q "$service"; then
        echo -e "${GREEN}✅ RUNNING${NC}"
    else
        echo -e "${RED}❌ STOPPED${NC}"
    fi
done

# Summary
echo ""
echo "📊 Verification Summary"
echo "======================="

total_tests=12
passed_tests=0

# Count passed tests (simplified)
if curl -sf "$FUSIO_URL/health" > /dev/null 2>&1; then ((passed_tests++)); fi
if curl -sf "$FUSIO_URL/" > /dev/null 2>&1; then ((passed_tests++)); fi
if curl -sf "$BACKEND_URL" > /dev/null 2>&1; then ((passed_tests++)); fi
if curl -sf "$DEV_PORTAL_URL" > /dev/null 2>&1; then ((passed_tests++)); fi
if docker exec trustai-mysql-fusio mysqladmin ping -h localhost --silent 2>/dev/null; then ((passed_tests++)); fi
if docker exec trustai-redis-fusio redis-cli -a trustai_redis_password ping 2>/dev/null | grep -q "PONG"; then ((passed_tests++)); fi

# Check if all services are running
running_services=0
for service in "${services[@]}"; do
    if docker ps --filter "name=$service" --filter "status=running" | grep -q "$service"; then
        ((running_services++))
    fi
done

passed_tests=$((passed_tests + running_services))

echo "Tests Passed: $passed_tests/$((total_tests + ${#services[@]}))"
echo "Success Rate: $(( passed_tests * 100 / (total_tests + ${#services[@]}) ))%"

if [ $passed_tests -gt 10 ]; then
    echo -e "${GREEN}🎉 Integration is working well!${NC}"
elif [ $passed_tests -gt 6 ]; then
    echo -e "${YELLOW}⚠️  Integration partially working. Check logs for issues.${NC}"
else
    echo -e "${RED}❌ Integration has issues. Please check the setup.${NC}"
fi

echo ""
echo "🔗 Useful URLs:"
echo "  • Fusio API: $FUSIO_URL"
echo "  • Backend Admin: $BACKEND_URL"
echo "  • Developer Portal: $DEV_PORTAL_URL"
echo "  • API Documentation: $FUSIO_URL/docs"
echo ""
echo "🛠️  Troubleshooting Commands:"
echo "  • View logs: docker-compose logs -f fusio"
echo "  • Check status: docker-compose ps"
echo "  • Restart services: docker-compose restart"
echo "  • Access shell: docker-compose exec fusio sh"
echo ""

# Health check recommendations
echo "📋 Next Steps:"
echo "  1. Configure your TrustAI services to use Fusio endpoints"
echo "  2. Set up API keys for your tenants"
echo "  3. Test with real TrustAI workflows"
echo "  4. Configure monitoring and alerting"
echo "  5. Set up backup procedures"
echo ""