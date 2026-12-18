"""Tự động xét điều kiện tham gia đợt qua HTTP trên CSDL kiểm thử (schema + tests/seed_dev.php).

Quy tắc đợt do Quản trị viên lưu trong form đợt; dữ liệu học vụ chính thức do Quản trị viên nhập (Excel/tay);
hệ thống xét đủ / không đạt / thiếu dữ liệu kèm lý do; Trưởng bộ môn xác nhận hàng loạt hoặc ngoại lệ có lý do;
sinh viên chỉ được đăng ký khi đã có trong danh sách chính thức, và không tự sửa được tín chỉ/GPA.
INTERNSHIP_TEST_DB phải là internship_roles_mcmf_* (dùng chung bộ trợ giúp của test_project_matching_http.py).
"""
import io, json, uuid, urllib.request, urllib.error
from pathlib import Path
from bs4 import BeautifulSoup
from openpyxl import Workbook

helpers = {'__file__': __file__}
source = (Path(__file__).parent / 'test_preferred_lecturer_http.py').read_text(encoding='utf-8')
exec(compile(source.split("tag = 'PREF-'")[0], 'eligibility_helpers', 'exec'), helpers)
sql, Browser, base = helpers['sql'], helpers['Browser'], helpers['helpers']['base']
tag = 'ELIG-' + uuid.uuid4().hex[:8]
passed = 0


def check(label, ok):
    global passed
    assert ok, 'FAIL ' + label
    passed += 1
    print('PASS ' + label, flush=True)


admin = Browser('admin', 'Admin@123'); student = Browser('sv001', 'Sv@12345'); head = Browser('tbm001', 'Tbm@12345')
lecturer = Browser('gv001', 'Gv@12345'); enterprise = Browser('dn001', 'Dn@12345')
sid = int(sql("SELECT id FROM users WHERE username='sv001'")); lid = int(sql("SELECT id FROM users WHERE username='gv001'"))
head_id = int(sql("SELECT id FROM users WHERE username='tbm001'"))


def clone(label, cohort='K99', active=1):
    uid = int(sql(f"INSERT INTO users(username,email,password,full_name,status) SELECT '{tag}-{label}','{tag}-{label}@example.test',password,'Sinh viên {label}',{active} FROM users WHERE id={sid}; SELECT LAST_INSERT_ID()"))
    sql(f"INSERT INTO user_roles(user_id,role_id) SELECT {uid},id FROM roles WHERE name='student'")
    profile = json.dumps({'major': 'Công nghệ thông tin', 'cohort': cohort, 'class': 'L99'}, ensure_ascii=False)
    sql(f"INSERT INTO project_profiles(user_id,kind,fields) VALUES({uid},'student','{profile}')")
    return uid


a, b, c, out, locked = clone('A'), clone('B'), clone('C'), clone('OUT', 'K98'), clone('LOCKED', active=0)
pid = int(sql(f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES('{tag}','{tag}','internship',CURDATE()-INTERVAL 1 DAY,CURDATE()+INTERVAL 8 DAY,'active'); SELECT LAST_INSERT_ID()"))
period = dict(zip(['code', 'name', 'type', 'start_date', 'end_date', 'status'],
                  sql(f"SELECT code,name,type,start_date,end_date,status FROM internship_periods WHERE id={pid}").split('\t')))

# 1. Quy tắc đợt: Quản trị viên lưu qua form; giá trị sai bị từ chối, không ghi.
rules = {'rules[cohorts]': 'K99', 'rules[min_credits]': '100', 'rules[min_gpa]': '2.0', 'rules[allowed_statuses][]': ['studying']}
check('invalid rule (GPA 5) rejected', admin.call('/periods/update', {'id': pid, **period, **rules, 'rules[min_gpa]': '5'})[0] == 422
      and sql(f'SELECT eligibility_rules IS NULL FROM internship_periods WHERE id={pid}') == '1')
check('admin saves period rules', admin.call('/periods/update', {'id': pid, **period, **rules})[0] in (200, 302)
      and json.loads(sql(f'SELECT eligibility_rules FROM internship_periods WHERE id={pid}'))['min_credits'] == 100)
check('department head cannot change period rules', head.call('/periods/update', {'id': pid, **period, **rules})[0] == 403)

# 2. Dữ liệu học vụ chính thức: chỉ Quản trị viên nhập; Excel lỗi một dòng thì không ghi dòng nào.
def upload(browser, content, name='records.xlsx'):
    boundary = '----' + uuid.uuid4().hex
    parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="_csrf"\r\n\r\n{browser.token}\r\n'.encode()]
    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="records"; filename="{name}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode() + content + b'\r\n')
    parts.append(f'--{boundary}--\r\n'.encode())
    req = urllib.request.Request(base + '/academic-records/import', data=b''.join(parts),
                                 headers={'Content-Type': 'multipart/form-data; boundary=' + boundary})
    try:
        r = browser.opener.open(req)
    except urllib.error.HTTPError as e:
        r = e
    with r:
        return r.status, r.read().decode()


def book(rows):
    w = Workbook(); s = w.active; s.append(['Mã sinh viên', 'Số tín chỉ tích lũy', 'GPA', 'Trạng thái học tập'])
    for row in rows:
        s.append(row)
    buf = io.BytesIO(); w.save(buf); return buf.getvalue()


def records():
    return int(sql(f"SELECT COUNT(*) FROM student_academic_records r JOIN users u ON u.id=r.student_id WHERE u.username LIKE '{tag}-%'"))


check('student cannot open academic records', student.call('/academic-records')[0] == 403)
check('department head cannot import academic records', upload(head, book([[f'{tag}-A', 120, 3.1, 'Đang học']]))[0] == 403 and records() == 0)
upload(admin, book([[f'{tag}-A', 120, 3.1, 'Đang học'], [f'{tag}-B', 60, 3.0, 'Đang học'], ['KHONG-TON-TAI', 10, 2, 'Đang học']]))
check('Excel with an unknown student code writes nothing', records() == 0)
upload(admin, book([[f'{tag}-A', 120, 3.1, 'Đang học'], [f'{tag}-B', 60, 3.0, 'Đang học'], [f'{tag}-OUT', 130, 3.5, 'Đang học']]))
check('valid Excel imports official records', records() == 3)
check('student cannot write own credits/GPA', student.call('/academic-records/save', {'student_id': sid, 'credits_earned': 400, 'gpa': 4})[0] == 403)

# 3. Kết quả xét tự động có lý do; chưa xác nhận thì chưa vào danh sách chính thức.
def page(browser, query=''):
    code, html, _ = browser.call(f'/periods/eligibility?period_id={pid}{query}')
    assert code == 200, html[:300]
    return BeautifulSoup(html, 'html.parser')


html = page(head, '&scope=all&keyword=' + tag)
text = html.get_text(' ')
check('evaluation lists eligible, ineligible with credit reason, and missing data', f'{tag}-A' in text and '60/100' in text and 'Chưa có dữ liệu học tập chính thức' in text)
check('out-of-scope cohort hidden from the default view', f'{tag}-OUT' not in text)
check('summary counts are shown', html.select_one('[data-stat="pending_confirm"]') is not None)
check('admin can view the evaluation', admin.call(f'/periods/eligibility?period_id={pid}')[0] == 200)
for client in [lecturer, enterprise, student]:
    check(f'{client.username} cannot view the evaluation', client.call(f'/periods/eligibility?period_id={pid}')[0] == 403)
check('no one is on the official list before confirmation', sql(f'SELECT COUNT(*) FROM project_eligible_students WHERE period_id={pid}') == '0')

tid = int(sql(f"INSERT INTO topics(code,name,description,type,period_id,proposer_id,status,max_students) VALUES('{tag}-T','Đề tài hợp lệ','Mô tả','internship',{pid},{lid},'approved',4); SELECT LAST_INSERT_ID()"))
student_b = Browser(f'{tag}-B', 'Sv@12345')
student_b.call('/wishes/save', {'period_id': pid, 'topic_id_1': tid})
check('ineligible student cannot register via forged POST', sql(f'SELECT COUNT(*) FROM topic_wishes WHERE period_id={pid} AND student_id={b}') == '0')
code, html, _ = student_b.call('/wishes')
check('student sees the concrete reason', code == 200 and '60/100' in html)

# 4. Xác nhận: Quản trị viên chỉ xem; TBM xác nhận hàng loạt chỉ thêm SV đạt; ngoại lệ phải có lý do.
check('admin cannot confirm', admin.call('/periods/eligibility', {'period_id': pid, 'action': 'confirm_all'})[0] == 403)
check('CSRF required', head.call('/periods/eligibility', {'period_id': pid, 'action': 'confirm_all', '_csrf': 'wrong'})[0] == 403)
head.call('/periods/eligibility', {'period_id': pid, 'action': 'confirm_selected', 'student_ids[]': [a, b, c, out]})
enrolled = sql(f'SELECT GROUP_CONCAT(student_id ORDER BY student_id) FROM project_eligible_students WHERE period_id={pid}')
check('selected confirmation adds only the eligible student', enrolled == str(a))
check('confirmation records the department head', sql(f'SELECT confirmed_by FROM project_eligible_students WHERE period_id={pid} AND student_id={a}') == str(head_id))
head.call('/periods/eligibility', {'period_id': pid, 'action': 'exception', 'student_id': c, 'reason': 'ngắn'})
check('exception without a real reason is rejected', sql(f'SELECT COUNT(*) FROM project_eligible_students WHERE period_id={pid} AND student_id={c}') == '0')
head.call('/periods/eligibility', {'period_id': pid, 'action': 'exception', 'student_id': locked, 'reason': 'Bộ môn chấp thuận theo biên bản họp số 7'})
check('locked account cannot be an exception', sql(f'SELECT COUNT(*) FROM project_eligible_students WHERE period_id={pid} AND student_id={locked}') == '0')
head.call('/periods/eligibility', {'period_id': pid, 'action': 'exception', 'student_id': c, 'reason': 'Bộ môn chấp thuận theo biên bản họp số 7'})
check('exception with reason is stored', sql(f'SELECT exception_reason FROM project_eligible_students WHERE period_id={pid} AND student_id={c}') == 'Bộ môn chấp thuận theo biên bản họp số 7')
check('audit log records the confirmation', int(sql(f"SELECT COUNT(*) FROM audit_logs WHERE action='confirm_eligibility' AND target_id={pid}")) >= 2)

# 5. Sinh viên đã xác nhận đăng ký được; xét lại không xóa ai và không đổi phân công đã công bố.
student_a = Browser(f'{tag}-A', 'Sv@12345')
student_a.call('/wishes/save', {'period_id': pid, 'topic_id_1': tid})
check('confirmed student registers', sql(f'SELECT COUNT(*) FROM topic_wishes WHERE period_id={pid} AND student_id={a}') == '1')
sql(f"INSERT INTO topic_assignments(period_id,topic_id,student_id,lecturer_id,status,assignment_method) VALUES({pid},{tid},{a},{lid},'published','manual')")
admin.call('/academic-records/save', {'student_id': a, 'credits_earned': 40, 'gpa': 3.1, 'academic_status': 'studying', 'major': '', 'cohort': '', 'class_name': '', 'completed_courses': ''})
check('admin updates a record by hand', sql(f'SELECT credits_earned FROM student_academic_records WHERE student_id={a}') == '40')
html = page(head, '&scope=drift')
check('re-evaluation flags drift instead of deleting', f'{tag}-A' in html.get_text(' ')
      and sql(f'SELECT COUNT(*) FROM project_eligible_students WHERE period_id={pid} AND student_id={a}') == '1')
check('published assignment untouched by re-evaluation', sql(f"SELECT status FROM topic_assignments WHERE period_id={pid} AND student_id={a}") == 'published')
head.call('/periods/eligibility', {'period_id': pid, 'action': 'remove', 'student_ids[]': [a]})
check('student with business data cannot be removed', sql(f'SELECT COUNT(*) FROM project_eligible_students WHERE period_id={pid} AND student_id={a}') == '1')
with head.opener.open(base + f'/periods/eligibility/export?period_id={pid}') as r:
    from openpyxl import load_workbook
    sheet = load_workbook(io.BytesIO(r.read())).active
    check('export downloads a real spreadsheet with the list', r.status == 200 and 'spreadsheetml' in r.headers.get('Content-Type', '')
          and any(f'{tag}-A' in str(v) for row in sheet.values for v in row))
print(f'{passed} PASS, 0 FAIL')
