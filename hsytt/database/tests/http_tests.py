"""Functional HTTP checks. Run setup_http_fixtures.php on the test DB first."""
import http.cookiejar
import json
import os
import re
import sys
import urllib.error
import urllib.request

base = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:18089/hotel.php'
password = os.environ.get('HOTEL_HTTP_TEST_PASSWORD')
if not password:
    sys.exit('Set HOTEL_HTTP_TEST_PASSWORD and run setup_http_fixtures.php first.')
passed = 0

class Client:
    def __init__(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''

    def call(self, route, payload=None, csrf=True):
        headers = {'Accept': 'application/json'}
        data = None
        if payload is not None:
            data = json.dumps(payload).encode()
            headers['Content-Type'] = 'application/json'
            if csrf:
                headers['X-CSRF-Token'] = self.csrf
        request = urllib.request.Request(base + '?r=' + route, data=data, headers=headers)
        try:
            result = self.opener.open(request, timeout=15)
        except urllib.error.HTTPError as error:
            result = error
        return result.code, result.read().decode('utf-8')

    def login(self, portal, username):
        route = portal + '/login'
        status, body = self.call(route)
        assert status == 200, body[:300]
        self.csrf = re.search(r'name="_csrf" value="([^"]+)"', body).group(1)
        status, body = self.call(route, {'username': username, 'password': password})
        assert status == 200 and json.loads(body)['success'], body

def check(condition, label):
    global passed
    assert condition, label
    passed += 1
    print('PASS', label)

anonymous = Client()
check(anonymous.call('hotelBilling/index')[0] == 401, 'Staff route requires staff login')
check(anonymous.call('user/index')[0] == 404, 'Hotel entry cannot route into teacher controllers')
customer = Client()
customer.login('hotelPortal', 'guest_m001')
check(customer.call('hotelBilling/index')[0] == 401, 'Customer session grants no employee permissions')
check(customer.call('hotelPortal/pay', {})[0] == 501, 'Online payment explicitly unavailable')
check(customer.call('hotelPortal/pay', {}, csrf=False)[0] == 403, 'POST requires CSRF token')
check(customer.call('hotelPortal/book')[0] == 405, 'GET cannot create booking')
check(customer.call('hotelPortal/order&order_id=1')[0] == 200, 'Customer can read own order')
check(customer.call('hotelPortal/statements&order_id=1')[0] == 200, 'Customer can read own daily statements')
other = Client()
other.login('hotelPortal', 'guest_plain')
check(other.call('hotelPortal/order&order_id=1')[0] == 404, 'Other customer cannot read order')
check(other.call('hotelPortal/statements&order_id=1')[0] == 404, 'Other customer cannot read statements')
check(other.call('hotelPortal/cancelOrder', {'order_id': 1, 'cancel_reason': 'test'})[0] == 404, 'Other customer cannot cancel order')
for username, denied, allowed in [
    ('test_front_a','hotelNightAudit/run','hotelStay/index'),
    ('test_house','hotelBilling/addExpense','hotelService/preferences'),
    ('test_manager','hotelStay/assignRooms','hotelNightAudit/index'),
    ('test_admin','hotelCheckout/settle','hotelAdmin/index'),
]:
    client = Client()
    client.login('hotelAuth', username)
    check(client.call(denied, {})[0] == 403, username + ' denied forbidden operation')
    if username != 'test_front_a':
        for route in ('hotelDashboard/celebrate', 'hotelDashboard/lostItem', 'hotelStay/welcome'):
            check(client.call(route, {})[0] == 403, username + ' cannot perform ' + route)
    if username != 'test_house':
        check(client.call('hotelService/lostItem', {})[0] == 403, username + ' cannot register lost property')
    status, body = client.call(allowed)
    check(status == 200, username + ' allowed own module: ' + str(status))
check(anonymous.call('hotelPortal/available&checkin=2027-02-01&checkout=2027-02-03')[0] == 200,
      'Public availability returns room-type inventory')
print('RESULT HTTP passed=' + str(passed))
