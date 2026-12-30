"""Functional HTTP checks. Run setup_http_fixtures.php on the test DB first."""
import http.cookiejar
import json
import os
import re
import secrets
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
check(anonymous.call('user/index')[0] == 404, 'Hotel entry rejects controllers outside the allowlist')
customer = Client()
customer.login('hotelPortal', 'guest_m001')
check(customer.call('hotelBilling/index')[0] == 401, 'Customer session grants no employee permissions')
check(customer.call('hotelPortal/pay', {})[0] == 422, 'Online payment requires successful demo confirmation')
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
pay_client = Client()
pay_client.login('hotelPortal','guest_m001')
request_id = secrets.token_hex(12)
pay_payload = {
    'simulate_success':'1', 'order_request_key':'http-order-'+request_id, 'request_key':'http-pay-'+request_id,
    'checkin':'2027-02-01', 'checkout':'2027-02-03', 'contact_name':'程知遥', 'contact_phone':'10000001001',
    'remark':'HTTP支付回归', 'room_requests':[{'room_type_id':1,'quantity':1}]
}
code, body = pay_client.call('hotelPortal/pay', pay_payload)
check(code == 201 and json.loads(body).get('success'), 'Successful demo payment confirms online reservation')
summary = json.loads(body)['data']
code, replay = pay_client.call('hotelPortal/pay', pay_payload)
check(code == 201 and json.loads(replay)['data'] == summary, 'Identical payment retry returns the original order')
check(pay_client.call('hotelPortal/pay', dict(pay_payload, request_key='different-'+request_id))[0] == 409,
      'A different payment key cannot charge the same reservation again')
def available_count():
    code, response = pay_client.call('hotelPortal/available&checkin=2027-02-01&checkout=2027-02-03')
    assert code == 200
    return next(row['available_count'] for row in json.loads(response)['data']['room_types'] if int(row['id']) == 1)
before = available_count()
check(pay_client.call('hotelPortal/pay', dict(pay_payload, order_request_key='second-'+request_id))[0] == 409,
      'Payment key already used by a different reservation is rejected')
check(available_count() == before, 'Failed prepayment releases the new reservation and its inventory')
check(pay_client.call('hotelPortal/myOrders')[0] == 200, 'Paid reservation appears in My Reservations')
for account, pages, denied in [
    ('test_front_a', ['hotelRoomStatus/index','hotelShift/index','hotelStay/index','hotelStay/history&q=301','hotelBilling/index','hotelCheckout/index','hotelReservation/index','hotelReport/index','hotelReport/exportCsv'], ['hotelAdmin/index','hotelProfile/index','hotelService/index']),
    ('test_manager', ['hotelAdmin/index','hotelRoomStatus/index','hotelShift/index','hotelProfile/index','hotelStay/history&status=settled','hotelNightAudit/index','hotelReport/index&start_date=2027-01-10&end_date=2027-01-11&detail=2027-01-10'], []),
    ('test_market', ['hotelProfile/index','hotelAdmin/index'], ['hotelBilling/index','hotelRoomStatus/index']),
    ('test_house', ['hotelService/index','hotelRoomStatus/index'], ['hotelProfile/index']),
    ('test_admin', ['hotelAdmin/index'], ['hotelProfile/index','hotelRoomStatus/index','hotelReport/index']),
]:
    client = Client()
    client.login('hotelAuth',account)
    for route in pages:
        code, html = client.call(route)
        check(code == 200 and 'Fatal error' not in html and 'Warning:' not in html, account+' '+route+' '+str(code))
        if route == 'hotelAdmin/index':
            for form, owner in [('userForm','test_admin'),('memForm','test_market'),('rtForm','test_market'),('rmForm','test_market')]:
                check(('id="'+form+'"' in html) == (account == owner), account+' form boundary '+form)
    for route in denied:
        check(client.call(route)[0] == 403, account+' denied '+route)
    if account in ('test_front_a', 'test_house', 'test_manager'):
        _, board = client.call('hotelRoomStatus/index')
        check(all('data-state="'+code+'"' in board for code in ('VC','VD','OC','OD','OO','OS')),account+' room status filters')
        check(('data-inspect="' in board)==(account=='test_house'),account+' inspection control')
        if account != 'test_house':
            check(client.call('hotelRoomStatus/inspectRoom',{'room_id':1})[0]==403,account+' cannot inspect rooms')
    if account == 'test_manager':
        for write in ['hotelShift/close','hotelAdmin/saveRoomType','hotelProfile/save','hotelProfile/reviewPair','hotelService/complete']:
            check(client.call(write,{})[0] == 403,'Manager read only: '+write)
print('RESULT HTTP passed=' + str(passed))
