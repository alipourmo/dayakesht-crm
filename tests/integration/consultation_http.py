#!/usr/bin/env python3
"""Real HTTP upload/download check. Runs only in disposable GitHub Actions DB."""
import base64
import http.cookiejar
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
os.chdir(ROOT)
if os.environ.get('GITHUB_ACTIONS') != 'true':
    raise SystemExit('Refusing: HTTP test runs only in disposable GitHub Actions CI')
# The fixture checks all test-DB guard conditions and the marker before writing.
fixture = json.loads(subprocess.check_output(['php', 'tests/integration/consultation_http_fixture.php']))
env_path = ROOT / '.env'
# Refuse to overwrite an existing deployment's environment file.
with env_path.open('x', encoding='utf-8') as env_file:
    env_file.write('# disposable CI environment; DB settings are inherited\n')

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def client():
    return urllib.request.build_opener(NoRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def request(c, path, data=None, headers=None):
    req = urllib.request.Request(base + path, data=data, headers=headers or {})
    try:
        response = c.open(req, timeout=10)
    except urllib.error.HTTPError as err:
        response = err
    with response:
        body = response.read()
        if response.status >= 500:
            log.flush()
            log.seek(0)
            raise RuntimeError(f'HTTP {response.status} on {path}; server log: {log.read().decode(errors="replace")}')
        return response.status, body, response.headers

def token(body):
    match = re.search(rb'name="_token" value="([a-f0-9]+)"', body)
    if not match:
        raise AssertionError('CSRF token missing from rendered page')
    return match.group(1).decode()

def invoice_version(c, path):
    status, body, _ = request(c, path + '/edit')
    match = re.search(rb'name="version" value="(\d+)"', body)
    assert status == 200 and match, 'Invoice version missing'
    return match.group(1).decode()

def invoice_issue_version(c, path):
    status, body, _ = request(c, path)
    match = re.search(rb'name="version" value="(\d+)"', body)
    assert status == 200 and match, 'Invoice issue version missing'
    return match.group(1).decode()

def login(c, username, token_page):
    status, body, _ = request(c, '/login')
    assert status == 200
    form = urllib.parse.urlencode({'_token': token(body), 'username': username, 'password': fixture['password']}).encode()
    status, _, _ = request(c, '/login', form)
    assert status == 302, f'login failed: {status}'
    status, body, _ = request(c, token_page)
    assert status == 200, f'authenticated page failed: {status}'
    return token(body), body

def multipart(csrf, content, filename):
    boundary = 'testBoundary198274'
    chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="_token"\r\n\r\n{csrf}\r\n'.encode(),
              f'--{boundary}\r\nContent-Disposition: form-data; name="attachment"; filename="{filename}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode(),
              content, f'\r\n--{boundary}--\r\n'.encode()]
    return b''.join(chunks), {'Content-Type': 'multipart/form-data; boundary=' + boundary}

def backup_multipart(csrf, confirmation, content):
    boundary = 'backupTestBoundary72641'
    chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="_token"\r\n\r\n{csrf}\r\n'.encode(),
              f'--{boundary}\r\nContent-Disposition: form-data; name="confirmation"\r\n\r\n{confirmation}\r\n'.encode(),
              f'--{boundary}\r\nContent-Disposition: form-data; name="backup"; filename="fixture.sql"\r\nContent-Type: application/sql\r\n\r\n'.encode(),
              content, f'\r\n--{boundary}--\r\n'.encode()]
    return b''.join(chunks), {'Content-Type': 'multipart/form-data; boundary=' + boundary}

server = None
try:
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        port = listener.getsockname()[1]
    base = f'http://127.0.0.1:{port}'
    env = os.environ.copy()
    for target, source in [('DB_HOST','TEST_DB_HOST'), ('DB_PORT','TEST_DB_PORT'), ('DB_DATABASE','TEST_DB_NAME'), ('DB_USERNAME','TEST_DB_USER'), ('DB_PASSWORD','TEST_DB_PASSWORD')]:
        env[target] = env.get(source, '')
    env.update({'APP_URL': base, 'APP_FORCE_HTTPS': 'false', 'APP_DEBUG': 'false'})
    with tempfile.TemporaryFile() as log:
        server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', 'public', 'public/index.php'], env=env, stdout=log, stderr=log)
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError('HTTP test server exited')
            try:
                with socket.create_connection(('127.0.0.1', port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.05)
        else:
            raise RuntimeError('HTTP test server did not start')
        case = fixture['cases']['new']
        closed = fixture['cases']['closed']
        case_path = f'/consultations/{case}'
        allowed = client()
        csrf, initial_page = login(allowed, fixture['users']['allowed'], case_path)
        assert fixture['internal_marker'].encode() not in initial_page and 'ثبت یادداشت (داخلی)'.encode() not in initial_page
        internal = client()
        _, internal_page = login(internal, fixture['users']['internal'], case_path)
        assert fixture['internal_marker'].encode() in internal_page and 'ثبت یادداشت (داخلی)'.encode() in internal_page
        manager = client()
        manager_csrf, _ = login(manager, fixture['users']['followup_manager'], case_path)
        followup_form = urllib.parse.urlencode({'_token': manager_csrf, 'description': 'FOLLOWUP-QUEUE-HTTP', 'due_on': '1404/01/01', 'assigned_user_id': fixture['user_ids']['followup_manager']}).encode()
        assert request(manager, case_path + '/followups', followup_form)[0] == 302
        queue_path = '/consultations/followups/manage'
        assert request(allowed, queue_path)[0] == 403
        status, queue_page, _ = request(manager, queue_path)
        assert status == 200 and b'FOLLOWUP-QUEUE-HTTP' in queue_page
        assert fixture['internal_marker'].encode() not in queue_page
        assert b'FOLLOWUP-QUEUE-HTTP' not in request(manager, queue_path + '?status=done')[1]
        # Only inert or invalid SQL is uploaded: no production data or destructive
        # restore. Inspect the actual workspace directory for leaked temporary files.
        backup_manager = client()
        backup_csrf, _ = login(backup_manager, fixture['users']['backup_manager'], '/backups')
        exports = ROOT / 'storage' / 'exports'
        uploads_before = set(exports.glob('.restore-upload-*')) | set(exports.glob('uploaded-*.sql'))
        backups_before = set(exports.glob('dayakesht-*.sql'))
        try:
            upload, headers = backup_multipart(csrf, 'بازیابی', b'invalid signature')
            assert request(allowed, '/backups/restore', upload, headers)[0] == 403
            upload, headers = backup_multipart('', 'بازیابی', b'invalid signature')
            assert request(backup_manager, '/backups/restore', upload, headers)[0] == 419
            upload, headers = backup_multipart(backup_csrf, 'incorrect', b'invalid signature')
            assert request(backup_manager, '/backups/restore', upload, headers)[0] == 302
            assert 'عبارت تأیید بازیابی صحیح نیست'.encode() in request(backup_manager, '/backups')[1]
            upload, headers = backup_multipart(backup_csrf, 'بازیابی', b'invalid signature')
            assert request(backup_manager, '/backups/restore', upload, headers)[0] == 302
            assert 'امضای فایل پشتیبان'.encode() in request(backup_manager, '/backups')[1]
            upload, headers = backup_multipart(backup_csrf, 'بازیابی', b'-- DAYAKESHT BACKUP\nTHIS IS INVALID SQL;\n')
            assert request(backup_manager, '/backups/restore', upload, headers)[0] == 302
            assert 'ممکن است بخشی از داده‌ها تغییر کرده باشد'.encode() in request(backup_manager, '/backups')[1]
            assert len(set(exports.glob('dayakesht-*.sql')) - backups_before) == 1
            assert (set(exports.glob('.restore-upload-*')) | set(exports.glob('uploaded-*.sql'))) == uploads_before
        finally:
            for generated in set(exports.glob('dayakesht-*.sql')) - backups_before:
                generated.unlink()
        sample_client = client()
        sample_csrf, sample_page = login(sample_client, fixture['users']['sample'], case_path)
        sample_form = urllib.parse.urlencode({'_token': sample_csrf, 'sample_type': 'soil', 'description': 'SAMPLE-HTTP-MARKER', 'collected_on': '1403/01/01'}).encode()
        assert request(allowed, case_path + '/samples', sample_form)[0] == 403
        assert request(sample_client, case_path + '/samples', sample_form)[0] == 302
        status, sample_page, _ = request(sample_client, case_path)
        assert status == 200 and b'SAMPLE-HTTP-MARKER' in sample_page and 'ثبت نمونه'.encode() in sample_page
        sample_match = re.search(rb'<option value="(\d+)">(SMP-[A-F0-9]+)', sample_page)
        assert sample_match, 'Sample choice missing from lab request form'
        sample_code = sample_match.group(2).decode()
        sample_index = '/consultations/samples?' + urllib.parse.urlencode({'q': sample_code, 'type': 'soil'})
        assert request(allowed, sample_index)[0] == 403
        status, sample_index_page, _ = request(sample_client, sample_index)
        assert status == 200 and sample_code.encode() in sample_index_page and b'SAMPLE-HTTP-MARKER' not in sample_index_page
        other_type = '/consultations/samples?' + urllib.parse.urlencode({'q': sample_code, 'type': 'water'})
        assert sample_code.encode() not in request(sample_client, other_type)[1].split(b'<tbody>', 1)[1]
        lab_form = urllib.parse.urlencode({'_token': sample_csrf, 'sample_id': sample_match.group(1).decode(), 'laboratory_party_id': fixture['laboratory'], 'requested_tests': 'LAB-HTTP-MARKER', 'requested_on': '1403/01/01'}).encode()
        assert request(allowed, case_path + '/lab-requests', lab_form)[0] == 403
        assert request(sample_client, case_path + '/lab-requests', lab_form)[0] == 302
        status, lab_page, _ = request(sample_client, case_path)
        assert status == 200 and b'LAB-HTTP-MARKER' in lab_page and 'ثبت درخواست آزمایش'.encode() in lab_page
        request_match = re.search(rb'<option value="(\d+)">LAB-', lab_page)
        assert request_match, 'Lab request choice missing from result form'
        result_form = urllib.parse.urlencode({'_token': sample_csrf, 'laboratory_request_id': request_match.group(1).decode(), 'entry_type': 'result', 'reported_on': '1403/01/01', 'result_text': 'RESULT-HTTP-PRIVATE-MARKER'}).encode()
        lab_only = client()
        lab_only_csrf, _ = login(lab_only, fixture['users']['lab_only'], case_path)
        lab_code = re.search(rb'<option value="\d+">(LAB-[A-F0-9]+)', lab_page).group(1).decode()
        lab_index = '/consultations/laboratory-requests?' + urllib.parse.urlencode({'q': lab_code})
        assert request(allowed, lab_index)[0] == 403
        status, lab_index_page, _ = request(lab_only, lab_index)
        assert status == 200 and lab_code.encode() in lab_index_page and b'LAB-HTTP-MARKER' not in lab_index_page
        wildcard_index = '/consultations/laboratory-requests?' + urllib.parse.urlencode({'q': lab_code + '%'})
        assert lab_code.encode() not in request(lab_only, wildcard_index)[1].split(b'<tbody>', 1)[1]
        delivery_fields = {'_token': sample_csrf, 'laboratory_request_id': request_match.group(1).decode(), 'delivered_on': '1403/01/01', 'recipient_name': 'DELIVERY-HTTP-MARKER'}
        delivery_form = urllib.parse.urlencode(delivery_fields).encode()
        assert request(lab_only, case_path + '/lab-deliveries', delivery_form)[0] == 403
        bad_csrf = dict(delivery_fields, _token='')
        assert request(sample_client, case_path + '/lab-deliveries', urllib.parse.urlencode(bad_csrf).encode())[0] == 419
        assert request(sample_client, case_path + '/lab-deliveries', delivery_form)[0] == 302
        status, delivery_page, _ = request(sample_client, case_path)
        assert status == 200 and b'DELIVERY-HTTP-MARKER' in delivery_page and 'ثبت تحویل نمونه'.encode() in delivery_page
        delivery_match = re.search(rb'name="delivery_id" value="(\d+)"', delivery_page)
        assert delivery_match, 'Delivery correction form missing'
        correction_fields = {'_token': sample_csrf, 'delivery_id': delivery_match.group(1).decode(), 'expected_correction_id': '0', 'delivered_on': '1403/01/02', 'recipient_name': 'CORRECTED-DELIVERY-MARKER', 'reason': 'HTTP correction test'}
        correction_data = urllib.parse.urlencode(correction_fields).encode()
        assert request(lab_only, case_path + '/lab-delivery-corrections', correction_data)[0] == 403
        assert request(sample_client, case_path + '/lab-delivery-corrections', urllib.parse.urlencode(dict(correction_fields, _token='')).encode())[0] == 419
        assert request(sample_client, case_path + '/lab-delivery-corrections', correction_data)[0] == 302
        status, corrected_delivery, _ = request(sample_client, case_path)
        assert status == 200 and b'CORRECTED-DELIVERY-MARKER' in corrected_delivery and b'DELIVERY-HTTP-MARKER' in corrected_delivery
        assert request(sample_client, case_path + '/lab-delivery-corrections', correction_data)[0] == 302
        status, stale_delivery, _ = request(sample_client, case_path)
        assert status == 200 and 'اطلاعات تحویل تغییر کرده است'.encode() in stale_delivery
        status, limited_delivery_page, _ = request(lab_only, case_path)
        assert status == 200 and b'DELIVERY-HTTP-MARKER' not in limited_delivery_page and 'ثبت تحویل نمونه'.encode() not in limited_delivery_page
        assert request(lab_only, case_path + '/lab-results', result_form)[0] == 403
        assert request(sample_client, case_path + '/lab-results', result_form)[0] == 302
        status, result_page, _ = request(sample_client, case_path)
        assert status == 200 and b'RESULT-HTTP-PRIVATE-MARKER' in result_page and 'ثبت نتیجه یا اصلاحیه آزمایش'.encode() in result_page
        result_match = re.search(rb'<option value="(\d+)">RES-', result_page)
        assert result_match, 'Prior result choice missing'
        result_id = result_match.group(1).decode()
        result_review = case_path + f'/lab-results/{result_id}/review'
        review_form = urllib.parse.urlencode({'_token': sample_csrf, 'note': 'REVIEW-HTTP-PRIVATE-MARKER'}).encode()
        assert request(lab_only, result_review, review_form)[0] == 403
        assert request(sample_client, result_review, b'')[0] == 419
        assert request(sample_client, result_review, review_form)[0] == 302
        status, reviewed_page, _ = request(sample_client, case_path)
        assert status == 200 and b'REVIEW-HTTP-PRIVATE-MARKER' in reviewed_page and 'ثبت بررسی داخلی نتیجه آزمایش'.encode() in reviewed_page
        assert request(lab_only, case_path)[1].find(b'REVIEW-HTTP-PRIVATE-MARKER') == -1
        result_upload = case_path + f'/lab-results/{result_id}/attachments'
        png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
        data, headers = multipart(lab_only_csrf, png, 'result.png')
        assert request(lab_only, result_upload, data, headers)[0] == 403
        data, headers = multipart('', png, 'result.png')
        assert request(sample_client, result_upload, data, headers)[0] == 419
        data, headers = multipart(sample_csrf, png, 'result.png')
        assert request(sample_client, f'/consultations/{closed}/lab-results/{result_id}/attachments', data, headers)[0] == 302
        assert request(sample_client, result_upload, data, headers)[0] == 302
        status, with_result_file, _ = request(sample_client, case_path)
        result_file_match = re.search(rb'class="lab-result-attachment" href="[^"]*/attachments/(\d+)"', with_result_file)
        assert status == 200 and result_file_match, 'Private result file link missing'
        result_attachment = int(result_file_match.group(1))
        status, received_result, _ = request(sample_client, f'/attachments/{result_attachment}')
        assert status == 200 and received_result == png
        assert request(lab_only, f'/attachments/{result_attachment}')[0] == 403
        assert request(allowed, f'/attachments/{result_attachment}')[0] == 403
        assert request(client(), f'/attachments/{result_attachment}')[0] == 302
        correction_form = urllib.parse.urlencode({'_token': sample_csrf, 'laboratory_request_id': request_match.group(1).decode(), 'entry_type': 'correction', 'corrects_result_id': result_match.group(1).decode(), 'reported_on': '1403/01/02', 'result_text': 'CORRECTION-HTTP-MARKER'}).encode()
        assert request(sample_client, case_path + '/lab-results', correction_form)[0] == 302
        status, corrected_page, _ = request(sample_client, case_path)
        assert status == 200 and b'RESULT-HTTP-PRIVATE-MARKER' in corrected_page and b'CORRECTION-HTTP-MARKER' in corrected_page
        status, limited_page, _ = request(lab_only, case_path)
        assert status == 200 and b'LAB-HTTP-MARKER' in limited_page and b'RESULT-HTTP-PRIVATE-MARKER' not in limited_page and 'ثبت نتیجه یا اصلاحیه آزمایش'.encode() not in limited_page
        status, hidden_page, _ = request(allowed, case_path)
        assert status == 200 and b'SAMPLE-HTTP-MARKER' not in hidden_page and 'ثبت نمونه'.encode() not in hidden_page
        assert b'LAB-HTTP-MARKER' not in hidden_page and 'ثبت درخواست آزمایش'.encode() not in hidden_page
        # A genuine 1x1 PNG, detected by finfo rather than the client MIME type.
        png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
        data, headers = multipart('', png, 'valid.png')
        assert request(allowed, case_path + '/attachments', data, headers)[0] == 419
        data, headers = multipart(csrf, png, 'valid.png')
        assert request(allowed, case_path + '/attachments', data, headers)[0] == 302
        status, body, _ = request(allowed, case_path)
        assert status == 200 and 'ثبت پیوست'.encode() in body
        match = re.search(rb'/attachments/(\d+)', body)
        assert match, 'uploaded file link missing'
        attachment = int(match.group(1))
        status, received, headers = request(allowed, f'/attachments/{attachment}')
        assert status == 200 and received == png and headers.get('X-Content-Type-Options') == 'nosniff'
        denied = client()
        denied_csrf, _ = login(denied, fixture['users']['denied'], '/notifications')
        assert request(denied, f'/attachments/{attachment}')[0] == 403
        assert request(client(), f'/attachments/{attachment}')[0] == 302
        data, headers = multipart(denied_csrf, png, 'denied.png')
        assert request(denied, case_path + '/attachments', data, headers)[0] == 302
        data, headers = multipart(csrf, b'not an allowed file', 'invalid.txt')
        assert request(allowed, case_path + '/attachments', data, headers)[0] == 302
        data, headers = multipart(csrf, png, 'closed.png')
        assert request(allowed, f'/consultations/{closed}/attachments', data, headers)[0] == 302
        # A stale legacy draft must not be issued silently, even through HTTP.
        invoice_path = f"/invoices/{fixture['invoice']}"
        finance = client()
        finance_csrf, _ = login(finance, fixture['users']['finance'], invoice_path)
        issue_form = urllib.parse.urlencode({'_token': finance_csrf, 'version': invoice_issue_version(finance, invoice_path)}).encode()
        assert request(allowed, invoice_path + '/issue', issue_form)[0] == 403
        assert request(finance, invoice_path + '/issue', b'')[0] == 419
        assert request(finance, invoice_path + '/issue', issue_form)[0] == 302
        status, blocked_page, _ = request(finance, invoice_path)
        assert status == 200 and 'جمع پیش‌نویس با محاسبه دقیق متفاوت است'.encode() in blocked_page
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', str(fixture['invoice']), 'blocked'], check=True)
        update_form = urllib.parse.urlencode({'_token': finance_csrf, 'version': invoice_version(finance, invoice_path), 'party_id': fixture['party'], 'channel': 'direct', 'partner_id': '', 'issue_date': '1404/10/11', 'due_date': '', 'discount_total': '0', 'shipping_cost': '0', 'other_cost': '0', 'items[0][variant_id]': '', 'items[0][title]': 'HTTP invoice precision', 'items[0][quantity]': '0.1234', 'items[0][unit_price]': '1000', 'items[0][discount]': '0'}).encode()
        assert request(finance, invoice_path + '/update', update_form)[0] == 302
        status, reviewed_page, _ = request(finance, invoice_path)
        assert status == 200 and 'پیش‌نویس به‌روزرسانی شد'.encode() in reviewed_page
        issue_form = urllib.parse.urlencode({'_token': finance_csrf, 'version': invoice_issue_version(finance, invoice_path)}).encode()
        assert request(finance, invoice_path + '/issue', issue_form)[0] == 302
        status, issued_page, _ = request(finance, invoice_path)
        assert status == 200 and 'فاکتور صادر و سند حسابداری آن ثبت شد'.encode() in issued_page
        assert request(finance, invoice_path + '/issue', issue_form)[0] == 302
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', str(fixture['invoice']), 'issued'], check=True)
        precise_fields = {'_token': finance_csrf, 'party_id': fixture['party'], 'channel': 'direct', 'partner_id': '', 'issue_date': '1404/10/11', 'due_date': '', 'discount_total': '0', 'shipping_cost': '0', 'other_cost': '0', 'items[0][variant_id]': '', 'items[0][title]': 'HTTP precise amount', 'items[0][quantity]': '0.1234', 'items[0][unit_price]': '900719925474099.3', 'items[0][discount]': '0'}
        invalid_create = precise_fields.copy()
        invalid_create['items[0][discount]'] = ',,,'
        status, _, invalid_headers = request(finance, '/invoices', urllib.parse.urlencode(invalid_create).encode())
        assert status == 302 and invalid_headers.get('Location', '').endswith('/invoices/create')
        create_error = request(finance, '/invoices/create')[1]
        assert 'معتبر نیست'.encode() in create_error and b'value=",,,"' in create_error and b'value="900719925474099.3"' in create_error
        status, _, headers = request(finance, '/invoices', urllib.parse.urlencode(precise_fields).encode())
        match = re.search(r'/invoices/(\d+)$', headers.get('Location', ''))
        assert status == 302 and match, 'Precise invoice was not created'
        precise_id = match.group(1)
        precise_fields['version'] = invoice_version(finance, f'/invoices/{precise_id}')
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        second_finance = client()
        second_csrf, _ = login(second_finance, fixture['users']['finance'], f'/invoices/{precise_id}/edit')
        old_version = invoice_version(second_finance, f'/invoices/{precise_id}')
        assert old_version == precise_fields['version'] == invoice_issue_version(second_finance, f'/invoices/{precise_id}')
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(precise_fields).encode())[0] == 302
        stale_issue = urllib.parse.urlencode({'_token': second_csrf, 'version': old_version}).encode()
        assert request(second_finance, f'/invoices/{precise_id}/issue', stale_issue)[0] == 302
        assert 'پیش‌نویس پس از نمایش تغییر کرده است'.encode() in request(second_finance, f'/invoices/{precise_id}')[1]
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        for version in ('', '0', 'not-a-number'):
            invalid_issue = urllib.parse.urlencode({'_token': finance_csrf, 'version': version}).encode()
            assert request(finance, f'/invoices/{precise_id}/issue', invalid_issue)[0] == 302
            assert 'نسخه پیش‌نویس معتبر نیست'.encode() in request(finance, f'/invoices/{precise_id}')[1]
        invalid_issue = urllib.parse.urlencode({'_token': finance_csrf, 'version[]': '1'}).encode()
        assert request(finance, f'/invoices/{precise_id}/issue', invalid_issue)[0] == 302
        assert 'نسخه پیش‌نویس معتبر نیست'.encode() in request(finance, f'/invoices/{precise_id}')[1]
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        stale_fields = precise_fields.copy()
        stale_fields.update({'_token': second_csrf, 'version': old_version, 'items[0][unit_price]': '99'})
        assert request(second_finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(stale_fields).encode())[0] == 302
        conflict = request(second_finance, f'/invoices/{precise_id}/edit')[1]
        assert 'پیش‌نویس در نشست دیگری تغییر کرده است'.encode() in conflict and 'نسخه قدیمی یا نامعتبر'.encode() in conflict
        assert b'value="99"' in conflict and f'name="version" value="{old_version}"'.encode() in conflict
        assert request(second_finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(stale_fields).encode())[0] == 302
        request(second_finance, f'/invoices/{precise_id}/edit')
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        precise_fields['version'] = invoice_version(finance, f'/invoices/{precise_id}')
        assert precise_fields['version'] != old_version
        for invalid_version in ('', '0', 'not-a-number'):
            missing_version = precise_fields.copy()
            missing_version['version'] = invalid_version
            assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(missing_version).encode())[0] == 302
            assert 'نسخه پیش‌نویس معتبر نیست'.encode() in request(finance, f'/invoices/{precise_id}/edit')[1]
        missing_version = precise_fields.copy()
        del missing_version['version']
        missing_version['version[]'] = '1'
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(missing_version).encode())[0] == 302
        assert 'نسخه پیش‌نویس معتبر نیست'.encode() in request(finance, f'/invoices/{precise_id}/edit')[1]
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        for date_field, invalid_date in [('issue_date', ''), ('issue_date', '1402/12/30'), ('issue_date', '9999/01/01'), ('due_date', '1404/07/31'), ('due_date', 'not-a-date')]:
            invalid_dates = precise_fields.copy()
            invalid_dates[date_field] = invalid_date
            assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(invalid_dates).encode())[0] == 302
            status, date_page, _ = request(finance, f'/invoices/{precise_id}/edit')
            assert status == 200 and 'شمسی معتبر نیست'.encode() in date_page
            assert f'value="{invalid_date}"'.encode() in date_page
            subprocess.run(['php', 'tests/integration/http_invoice_dates.php', precise_id, '2026-01-01', 'null'], check=True)
            subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        array_date = precise_fields.copy()
        del array_date['issue_date']
        array_date['issue_date[]'] = '1404/10/11'
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(array_date).encode())[0] == 302
        assert 'شمسی معتبر نیست'.encode() in request(finance, f'/invoices/{precise_id}/edit')[1]
        subprocess.run(['php', 'tests/integration/http_invoice_dates.php', precise_id, '2026-01-01', 'null'], check=True)
        bad_create_date = precise_fields.copy()
        bad_create_date['issue_date'] = '1402/12/30'
        status, _, bad_date_headers = request(finance, '/invoices', urllib.parse.urlencode(bad_create_date).encode())
        assert status == 302 and bad_date_headers.get('Location', '').endswith('/invoices/create')
        assert 'شمسی معتبر نیست'.encode() in request(finance, '/invoices/create')[1]
        valid_dates = precise_fields.copy()
        valid_dates.update({'issue_date': '۱۴۰۴/۱۰/۱۱', 'due_date': '۱۴۰۵/۰۱/۰۱'})
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(valid_dates).encode())[0] == 302
        subprocess.run(['php', 'tests/integration/http_invoice_dates.php', precise_id, '2026-01-01', '2026-03-21'], check=True)
        precise_fields['version'] = invoice_version(finance, f'/invoices/{precise_id}')
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(precise_fields).encode())[0] == 302
        subprocess.run(['php', 'tests/integration/http_invoice_dates.php', precise_id, '2026-01-01', 'null'], check=True)
        precise_fields['version'] = invoice_version(finance, f'/invoices/{precise_id}')
        status, edit_page, _ = request(finance, f'/invoices/{precise_id}/edit')
        assert status == 200 and b'900719925474099.3' in edit_page, 'Edit form lost fractional rial'
        overflow_fields = precise_fields.copy()
        overflow_fields['items[0][unit_price]'] = '922337203685477580.8'
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(overflow_fields).encode())[0] == 302
        status, error_page, _ = request(finance, f'/invoices/{precise_id}/edit')
        assert status == 200 and 'مبلغ از محدوده'.encode() in error_page
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        for field in ('discount_total', 'shipping_cost', 'other_cost', 'items[0][unit_price]', 'items[0][discount]'):
            invalid_fields = precise_fields.copy()
            invalid_fields[field] = 'invalid money'
            assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(invalid_fields).encode())[0] == 302
            status, error_page, _ = request(finance, f'/invoices/{precise_id}/edit')
            assert status == 200 and 'معتبر نیست'.encode() in error_page and 'اطلاعات فرم را بررسی کنید'.encode() in error_page
            subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        restore_fields = precise_fields.copy()
        restore_fields.update({'issue_date': '۱۴۰۴/۱۰/۱۱', 'due_date': '۱۴۰۵/۰۱/۰۱', 'shipping_cost': '123.4', 'discount_total': '2.5', 'items[0][unit_price]': 'bad<price>', 'items[0][discount]': '1.2', 'items[1][variant_id]': '', 'items[1][title]': 'Second <row>', 'items[1][quantity]': '2', 'items[1][unit_price]': '78.9', 'items[1][discount]': '0'})
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(restore_fields).encode())[0] == 302
        status, restored, _ = request(finance, f'/invoices/{precise_id}/edit')
        assert status == 200 and '۱۴۰۴/۱۰/۱۱'.encode() in restored and b'value="123.4"' in restored and b'value="2.5"' in restored
        assert b'value="bad&lt;price&gt;"' in restored and b'value="1.2"' in restored and b'value="Second &lt;row&gt;"' in restored and b'value="78.9"' in restored
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        assert b'Second &lt;row&gt;' not in request(finance, f'/invoices/{precise_id}/edit')[1], 'Failed input was not consumed once'
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(restore_fields).encode())[0] == 302
        assert b'Second &lt;row&gt;' not in request(finance, '/invoices/create')[1], 'Failed input leaked to another form'
        assert b'Second &lt;row&gt;' not in request(finance, f'/invoices/{precise_id}/edit')[1], 'Mismatched form did not discard stale input'
        invalid_fields = precise_fields.copy()
        del invalid_fields['shipping_cost']
        invalid_fields['shipping_cost[]'] = '1'
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(invalid_fields).encode())[0] == 302
        assert 'معتبر نیست'.encode() in request(finance, f'/invoices/{precise_id}/edit')[1]
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        persian_fields = precise_fields.copy()
        persian_fields['items[0][unit_price]'] = '۹۰۰٬۷۱۹٬۹۲۵٬۴۷۴٬۰۹۹.۳'
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(persian_fields).encode())[0] == 302
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_draft'], check=True)
        precise_fields['version'] = invoice_version(finance, f'/invoices/{precise_id}')
        assert request(finance, f'/invoices/{precise_id}/update', urllib.parse.urlencode(precise_fields).encode())[0] == 302
        issue_form = urllib.parse.urlencode({'_token': finance_csrf, 'version': invoice_issue_version(finance, f'/invoices/{precise_id}')}).encode()
        assert request(finance, f'/invoices/{precise_id}/issue', issue_form)[0] == 302
        subprocess.run(['php', 'tests/integration/http_invoice_verify.php', precise_id, 'precise_issued'], check=True)
        create_only = client()
        create_only_csrf, create_only_page = login(create_only, fixture['users']['payment_create_only'], '/payments/create')
        assert 'علاوه بر مجوز ثبت به مجوز قطعی‌سازی نیاز دارد'.encode() in create_only_page
        denied_payment = urllib.parse.urlencode({'_token': create_only_csrf, 'request_key': 'denied-http-post', 'party_id': fixture['party'], 'type': 'receipt', 'amount': '100.05', 'method': 'cash', 'payment_date': '1404/10/11'}).encode()
        assert request(create_only, '/payments', denied_payment)[0] == 403
        payment_form_path = '/payments/create?' + urllib.parse.urlencode({'type': 'receipt', 'party_id': fixture['party'], 'invoice_id': precise_id})
        status, payment_page, _ = request(finance, payment_form_path)
        assert status == 200
        key_match = re.search(rb'name="request_key" value="([a-f0-9]+)"', payment_page)
        assert key_match, 'Payment idempotency key missing'
        payment_fields = {'_token': finance_csrf, 'request_key': key_match.group(1).decode(), 'party_id': fixture['party'], 'type': 'receipt', 'amount': '100.05', 'method': 'cash', 'payment_date': '1404/10/11', 'tracking_number': 'precision-http-' + precise_id, f'allocations[{precise_id}]': '100.05'}
        atomic_args = ['php', 'tests/integration/http_payment_atomic_state.php', str(fixture['party']), str(fixture['user_ids']['finance']), payment_fields['request_key']]
        initial_state = json.loads(subprocess.check_output(atomic_args))
        invalid_cases = [
            ('amount', 'bad', 'مبلغ تراکنش معتبر نیست'),
            ('amount', '', 'مبلغ تراکنش الزامی است'),
            ('amount', '-1', 'مبلغ تراکنش معتبر نیست'),
            (f'allocations[{precise_id}]', 'bad', 'مبلغ تخصیص معتبر نیست'),
            (f'allocations[{precise_id}]', '-1', 'مبلغ تخصیص معتبر نیست'),
            (f'allocations[{precise_id}]', '0.01', 'مبلغ تخصیص کمتر از حد قابل ثبت است'),
            ('payment_date', '1402/12/30', 'تاریخ تراکنش شمسی معتبر نیست'),
            ('payment_date', '', 'تاریخ تراکنش شمسی معتبر نیست'),
            ('payment_date', '9999/01/01', 'تاریخ تراکنش شمسی معتبر نیست'),
            ('method', 'invalid', 'روش تراکنش معتبر نیست'),
            ('type', 'invalid', 'نوع تراکنش معتبر نیست'),
            ('request_key', '', 'شناسه درخواست معتبر نیست'),
        ]
        for field, value, message in invalid_cases:
            invalid = payment_fields.copy(); invalid[field] = value
            status, _, headers = request(finance, '/payments', urllib.parse.urlencode(invalid).encode())
            assert status == 302 and '/payments/create?' in headers.get('Location', '')
            assert message.encode() in request(finance, payment_form_path)[1]
            assert json.loads(subprocess.check_output(atomic_args)) == initial_state, f'Invalid {field} changed financial state'
        invalid = payment_fields.copy(); invalid['method'] = 'cheque'; invalid['cheque[due_date]'] = '1402/12/30'
        assert request(finance, '/payments', urllib.parse.urlencode(invalid).encode())[0] == 302
        assert 'سررسید چک شمسی معتبر نیست'.encode() in request(finance, payment_form_path)[1]
        assert json.loads(subprocess.check_output(atomic_args)) == initial_state
        invalid = payment_fields.copy(); del invalid[f'allocations[{precise_id}]']; invalid[f'allocations[{precise_id}][]'] = '100'
        assert request(finance, '/payments', urllib.parse.urlencode(invalid).encode())[0] == 302
        assert 'مبلغ تخصیص معتبر نیست'.encode() in request(finance, payment_form_path)[1]
        assert json.loads(subprocess.check_output(atomic_args)) == initial_state
        over_due = payment_fields.copy()
        over_due['amount'] = over_due[f'allocations[{precise_id}]'] = '111148838803504'
        status, _, headers = request(finance, '/payments', urllib.parse.urlencode(over_due).encode())
        assert status == 302 and '/payments/create?' in headers.get('Location', '')
        assert 'تخصیص بیشتر از مانده'.encode() in request(finance, payment_form_path)[1]
        assert json.loads(subprocess.check_output(atomic_args)) == initial_state, 'Failed post retained a draft, sequence or key'
        invalid_cheque = payment_fields.copy()
        invalid_cheque.update({'method': 'cheque', 'cheque[number]': 'x' * 100})
        status, _, headers = request(finance, '/payments', urllib.parse.urlencode(invalid_cheque).encode())
        assert status == 302 and '/payments/create?' in headers.get('Location', '')
        assert json.loads(subprocess.check_output(atomic_args)) == initial_state, 'Failed cheque retained a partial ledger or key'
        # Persian digits and a fractional rial round exactly; reusing the same
        # key after rollback is safe, but not after a successful submission.
        payment_fields['amount'] = payment_fields[f'allocations[{precise_id}]'] = '۱۰۰.۰۵'
        payment_fields['payment_date'] = '۱۴۰۴/۱۰/۱۱'
        status, _, headers = request(finance, '/payments', urllib.parse.urlencode(payment_fields).encode())
        payment_match = re.search(r'/payments/(\d+)$', headers.get('Location', ''))
        assert status == 302 and payment_match, 'Receipt not created'
        payment_id = payment_match.group(1)
        subprocess.run(['php', 'tests/integration/http_payment_verify.php', payment_id, precise_id, 'posted'], check=True)
        assert request(finance, '/payments', urllib.parse.urlencode(payment_fields).encode())[0] == 302
        status, fresh_page, _ = request(finance, payment_form_path)
        assert status == 200
        new_key = re.search(rb'name="request_key" value="([a-f0-9]+)"', fresh_page)
        assert new_key
        overflow_payment = payment_fields.copy()
        overflow_payment['request_key'] = new_key.group(1).decode()
        overflow_payment['amount'] = '922337203685477580.8'
        assert request(finance, '/payments', urllib.parse.urlencode(overflow_payment).encode())[0] == 302
        status, payment_error, _ = request(finance, payment_form_path)
        assert status == 200 and 'مبلغ از محدوده'.encode() in payment_error
        subprocess.run(['php', 'tests/integration/http_payment_verify.php', payment_id, precise_id, 'posted'], check=True)
        void_form = urllib.parse.urlencode({'_token': finance_csrf, 'reason': 'HTTP precision test'}).encode()
        assert request(finance, f'/payments/{payment_id}/void', void_form)[0] == 302
        subprocess.run(['php', 'tests/integration/http_payment_verify.php', payment_id, precise_id, 'void'], check=True)
        # The direct check form must not leave draft payments or journal entries
        # after validation or posting fails, and requires financial posting access.
        checks_only = client()
        checks_csrf, checks_page = login(checks_only, fixture['users']['checks_only'], '/checks/create')
        assert 'به مجوز قطعی‌سازی پرداخت نیاز دارد'.encode() in checks_page
        assert request(checks_only, '/checks', urllib.parse.urlencode({'_token': checks_csrf}).encode())[0] == 403
        status, check_page, _ = request(finance, '/checks/create')
        check_key = re.search(rb'name="request_key" value="([a-f0-9]{40})"', check_page)
        assert status == 200 and check_key
        check_fields = {'_token': finance_csrf, 'request_key': check_key.group(1).decode(), 'type': 'received', 'number': 'HTTP-CHECK-' + precise_id, 'party_id': fixture['party'], 'amount': '100.05', 'issue_date': '1404/10/11', 'due_date': '1404/10/12', 'bank': '', 'branch': '', 'sayad_id': '', 'drawer': '', 'payee': '', 'notes': '', 'invoice_id': ''}
        check_state_args = ['php', 'tests/integration/http_payment_atomic_state.php', str(fixture['party']), str(fixture['user_ids']['finance']), check_fields['request_key'], 'checks.store']
        before_check = json.loads(subprocess.check_output(check_state_args))
        for field, value, message in [('type', 'bad', 'نوع چک معتبر نیست'), ('number', '', 'شماره چک الزامی است'), ('amount', 'bad', 'مبلغ چک معتبر نیست'), ('amount', '0.01', 'مبلغ چک کمتر از حد قابل ثبت است'), ('due_date', '1402/12/30', 'سررسید چک شمسی معتبر نیست'), ('issue_date', '1402/12/30', 'تاریخ صدور چک شمسی معتبر نیست'), ('request_key', '', 'شناسه درخواست معتبر نیست')]:
            invalid = check_fields.copy(); invalid[field] = value
            status, _, headers = request(finance, '/checks', urllib.parse.urlencode(invalid).encode())
            assert status == 302 and '/checks/create' in headers.get('Location', '')
            assert message.encode() in request(finance, '/checks/create')[1]
            assert json.loads(subprocess.check_output(check_state_args)) == before_check, f'Invalid check {field} changed financial state'
        bad = check_fields.copy(); del bad['amount']; bad['amount[]'] = '1'
        assert request(finance, '/checks', urllib.parse.urlencode(bad).encode())[0] == 302
        assert json.loads(subprocess.check_output(check_state_args)) == before_check
        # Failure after the payment draft has been created must roll it all back.
        bad = check_fields.copy(); bad['invoice_id'] = precise_id; bad['amount'] = '111148838803504'
        assert request(finance, '/checks', urllib.parse.urlencode(bad).encode())[0] == 302
        assert 'تخصیص بیشتر از مانده'.encode() in request(finance, '/checks/create')[1]
        assert json.loads(subprocess.check_output(check_state_args)) == before_check, 'Failed check post left partial state'
        check_fields.update({'amount': '۱۰۰.۰۵', 'issue_date': '۱۴۰۴/۱۰/۱۱', 'due_date': '۱۴۰۴/۱۰/۱۲'})
        status, _, headers = request(finance, '/checks', urllib.parse.urlencode(check_fields).encode())
        check_match = re.search(r'/checks/(\d+)$', headers.get('Location', ''))
        assert status == 302 and check_match
        check_id = check_match.group(1)
        subprocess.run(['php', 'tests/integration/http_check_verify.php', check_id, str(fixture['party'])], check=True)
        after_check = json.loads(subprocess.check_output(check_state_args))
        assert after_check['keys'] == 1 and after_check['checks'] == before_check['checks'] + 1
        assert request(finance, '/checks', urllib.parse.urlencode(check_fields).encode())[0] == 302
        assert json.loads(subprocess.check_output(check_state_args)) == after_check, 'Repeated check request changed state'
        invalid_transition = urllib.parse.urlencode({'_token': finance_csrf, 'to_status': 'pending', 'event_date': '1402/12/30'}).encode()
        assert request(finance, f'/checks/{check_id}/transition', invalid_transition)[0] == 302
        assert 'تاریخ رویداد چک شمسی معتبر نیست'.encode() in request(finance, f'/checks/{check_id}')[1]
        subprocess.run(['php', 'tests/integration/http_check_verify.php', check_id, str(fixture['party'])], check=True)
        # Expense input must not silently become zero or today's date.
        assert request(checks_only, '/expenses', urllib.parse.urlencode({'_token': checks_csrf}).encode())[0] == 403
        expense_state = ['php', 'tests/integration/http_expense_state.php', str(fixture['user_ids']['finance']), str(fixture['expense_category'])]
        before_expense = json.loads(subprocess.check_output(expense_state))
        expense_fields = {'_token': finance_csrf, 'title': 'HTTP expense test', 'category_id': fixture['expense_category'], 'amount': '100.05', 'expense_date': '1404/10/11', 'payment_method': 'cash', 'party_id': '', 'receipt_number': '', 'notes': ''}
        invalid_expenses = [('amount', 'abc', 'مبلغ هزینه معتبر نیست'), ('amount', '0.01', 'مبلغ هزینه کمتر از حد قابل ثبت است'), ('amount', '-1', 'مبلغ هزینه معتبر نیست'), ('expense_date', '1402/12/30', 'تاریخ هزینه شمسی معتبر نیست'), ('expense_date', '', 'تاریخ هزینه شمسی معتبر نیست'), ('category_id', fixture['inactive_expense_category'], 'دسته‌بندی هزینه معتبر نیست'), ('party_id', '-1', 'طرف حساب معتبر نیست'), ('payment_method', 'unknown', 'روش پرداخت معتبر نیست'), ('title', '', 'عنوان هزینه الزامی است')]
        for field, value, message in invalid_expenses:
            invalid = expense_fields.copy(); invalid[field] = value
            status, _, headers = request(finance, '/expenses', urllib.parse.urlencode(invalid).encode())
            assert status == 302 and '/expenses/create' in headers.get('Location', '')
            assert message.encode() in request(finance, '/expenses/create')[1]
            assert json.loads(subprocess.check_output(expense_state)) == before_expense, f'Invalid expense {field} changed state'
        invalid = expense_fields.copy(); del invalid['amount']; invalid['amount[]'] = '1'
        assert request(finance, '/expenses', urllib.parse.urlencode(invalid).encode())[0] == 302
        assert json.loads(subprocess.check_output(expense_state)) == before_expense
        expense_fields.update({'amount': '۱۰۰.۰۵', 'expense_date': '۱۴۰۴/۱۰/۱۱'})
        assert request(finance, '/expenses', urllib.parse.urlencode(expense_fields).encode())[0] == 302
        draft = json.loads(subprocess.check_output(expense_state))
        assert draft['count'] == before_expense['count'] + 1 and int(draft['expense']['amount']) == 1001 and draft['expense']['expense_date'] == '2026-01-01' and draft['expense']['status'] == 'draft' and draft['journal_count'] == 0
        expense_id = draft['expense']['id']
        post_expense = urllib.parse.urlencode({'_token': finance_csrf}).encode()
        assert request(finance, f'/expenses/{expense_id}/post', post_expense)[0] == 302
        posted = json.loads(subprocess.check_output(expense_state))
        assert posted['expense']['status'] == 'posted' and posted['expense']['journal_entry_id'] and posted['journal_count'] == 1 and posted['post_audit'] == 1
        assert request(finance, f'/expenses/{expense_id}/post', post_expense)[0] == 302
        assert json.loads(subprocess.check_output(expense_state)) == posted, 'Repeated expense posting changed state'
        # Keep two sessions open while the underlying role changes, as on a real host.
        second_session = client()
        second_csrf, second_page = login(second_session, fixture['users']['sample'], case_path)
        assert b'RESULT-HTTP-PRIVATE-MARKER' in second_page
        role_id = str(fixture['role_ids']['sample'])
        user_id = str(fixture['user_ids']['sample'])
        def mutate(operation, identifier, permission):
            subprocess.run(['php', 'tests/integration/http_permission_fixture.php', operation, identifier, permission], check=True)
        mutate('revoke', role_id, 'lab_results.view')
        for active_client in (sample_client, second_session):
            status, page, _ = request(active_client, case_path)
            assert status == 200 and b'RESULT-HTTP-PRIVATE-MARKER' not in page and 'ثبت نتیجه یا اصلاحیه آزمایش'.encode() not in page
            assert request(active_client, f'/attachments/{result_attachment}')[0] == 403
        denied_result = urllib.parse.urlencode({'_token': second_csrf, 'laboratory_request_id': request_match.group(1).decode(), 'entry_type': 'result', 'reported_on': '1403/01/01', 'result_text': 'SHOULD-NOT-BE-STORED'}).encode()
        # Route permission is still held; service independently denies missing view permission.
        assert request(second_session, case_path + '/lab-results', denied_result)[0] == 302
        mutate('revoke', role_id, 'samples.view')
        for active_client in (sample_client, second_session):
            status, page, _ = request(active_client, case_path)
            assert status == 200 and b'SAMPLE-HTTP-MARKER' not in page and b'LAB-HTTP-MARKER' not in page
            assert request(active_client, sample_index)[0] == 403
            assert request(active_client, lab_index)[0] == 403
        assert b'LAB-HTTP-MARKER' in request(lab_only, case_path)[1], 'Unrelated role was changed'
        mutate('grant', role_id, 'samples.view')
        mutate('grant', role_id, 'lab_results.view')
        for active_client in (sample_client, second_session):
            status, page, _ = request(active_client, case_path)
            assert status == 200 and b'RESULT-HTTP-PRIVATE-MARKER' in page
            assert request(active_client, f'/attachments/{result_attachment}')[0] == 200
            assert request(active_client, sample_index)[0] == 200 and request(active_client, lab_index)[0] == 200
        mutate('disable', user_id, 'samples.view')
        for active_client in (sample_client, second_session):
            status, _, headers = request(active_client, case_path)
            assert status == 302 and 'login' in headers.get('Location', ''), 'Disabled user retained access'
        subprocess.run(['php', 'tests/integration/consultation_http_verify.php', str(case), str(closed), str(attachment), str(result_attachment)], check=True)
        print('PASS: HTTP login, CSRF, private uploads, RBAC revocation across two sessions, regrant and deactivation')
finally:
    if server is not None:
        server.terminate()
        server.wait(timeout=10)
    env_path.unlink(missing_ok=True)
