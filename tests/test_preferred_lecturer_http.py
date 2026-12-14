"""Preferred supervisor: period-scoped form, tampered POSTs, old data and proposal deadlines.

Run on a schema + tests/seed_dev.php fixture and matching loopback server.
INTERNSHIP_TEST_DB must be internship_roles_mcmf_* (never the primary database).
"""
import json
from pathlib import Path
import re
import sys
import subprocess
import uuid
from bs4 import BeautifulSoup

sys.stdout.reconfigure(encoding='utf-8')
helpers = {}
source = (Path(__file__).parent / 'test_project_matching_http.py').read_text(encoding='utf-8')
exec(compile(source.split('suffix = uuid')[0], 'project_matching_http_helpers', 'exec'), helpers)
Browser = helpers['Browser']


def sql(query):
    # Windows mysql -e may convert Unicode argv through the local code page; stdin stays UTF-8.
    p = subprocess.run([helpers['mysql'], '-h', '127.0.0.1', '-P', '3306', '-u', 'root', '-BN',
                        '--default-character-set=utf8mb4', helpers['db']], input=query.encode('utf-8'), capture_output=True, check=True)
    return p.stdout.decode('utf-8').strip()
tag = 'PREF-' + uuid.uuid4().hex[:8]
passed = 0


def check(label, ok):
    global passed
    assert ok, 'FAIL ' + label
    passed += 1
    print('PASS ' + label, flush=True)


def period(label, start=-1, end=10, status='active', kind='graduation_project'):
    return int(sql(f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES "
                   f"('{tag}-{label}','{tag}-{label}','{kind}',CURDATE()+INTERVAL {start} DAY,CURDATE()+INTERVAL {end} DAY,'{status}'); SELECT LAST_INSERT_ID()"))


def lecturer(label, active=1, role='lecturer'):
    uid = int(sql(f"INSERT INTO users(username,email,password,full_name,status) SELECT '{tag}-{label}',"
                  f"'{tag}-{label}@example.test',password,'Giảng viên {label}',{active} FROM users WHERE username='gv001'; SELECT LAST_INSERT_ID()"))
    sql(f"INSERT INTO user_roles(user_id,role_id) SELECT {uid},id FROM roles WHERE name='{role}'")
    return uid


def topic(label, pid, lid, status='approved', quota=3):
    tid = int(sql(f"INSERT INTO topics(code,name,description,type,period_id,proposer_id,status,max_students) VALUES "
                  f"('{tag}-{label}','Đề tài {label}','Phạm vi đề tài','graduation_project',{pid},{lid},'{status}',2); SELECT LAST_INSERT_ID()"))
    sql(f"INSERT INTO project_topic_details(topic_id,supervisor_id,fields) VALUES ({tid},{lid},'{{}}')")
    if quota is not None:
        sql(f"INSERT INTO project_supervisor_quotas(period_id,lecturer_id,slots) VALUES({pid},{lid},{quota}) ON DUPLICATE KEY UPDATE slots=VALUES(slots)")
    return tid


student_id = int(sql("SELECT id FROM users WHERE username='sv001'"))
head_id = int(sql("SELECT id FROM users WHERE username='tbm001'"))
valid = int(sql("SELECT id FROM users WHERE username='gv001'"))
other, pending, rejected = lecturer('Khác'), lecturer('Chờ'), lecturer('Từ chối')
second_valid = lecturer('Bình')
sql(f"UPDATE users SET full_name='Trần Minh An' WHERE id={valid}; UPDATE users SET full_name='Nguyễn Hải Bình' WHERE id={second_valid}")
locked, missing, zero, wrong_role = lecturer('Khóa', 0), lecturer('Không chỉ tiêu'), lecturer('Không suất'), lecturer('Sai vai trò', role='student')
a, b, empty, ended, future = period('A'), period('B'), period('EMPTY'), period('ENDED', -10, -1), period('FUTURE', 2, 10)
for pid in [a, b, empty, ended, future]:
    sql(f"INSERT INTO project_eligible_students(period_id,student_id) VALUES({pid},{student_id})")
ta = topic('A1', a, valid)
topic('A2', a, valid)
topic('A3', a, second_valid)
tb = topic('B1', b, other)
topic('PENDING', a, pending, 'pending')
topic('REJECTED', a, rejected, 'rejected')
topic('LOCKED', a, locked)
topic('MISSING-QUOTA', a, missing, quota=None)
topic('ZERO-QUOTA', a, zero, quota=0)
topic('WRONG-ROLE', a, wrong_role)
ended_draft = topic('ENDED-DRAFT', ended, valid, 'draft')
ended_pending = topic('ENDED-PENDING', ended, valid, 'pending')
raw = {'fields': ['thuật toán'], 'keywords': ['giữ nguyên'], 'preferred_lecturer': other,
       'preferred_lecturers_by_period': {str(b): other}}
sql(f"INSERT INTO project_profiles(user_id,kind,fields) VALUES ({student_id},'student','{json.dumps(raw,ensure_ascii=False)}') "
    f"ON DUPLICATE KEY UPDATE fields=VALUES(fields)")
student = Browser('sv001', 'Sv@12345')
teacher = Browser('gv001', 'Gv@12345')
head = Browser('tbm001', 'Tbm@12345')


def profile():
    return json.loads(sql(f"SELECT fields FROM project_profiles WHERE user_id={student_id} AND kind='student'"))


def page(client, pid=None):
    path = '/project-matching' + (f'?period_id={pid}' if pid else '')
    code, html, _ = client.call(path)
    assert code == 200, (code, html[:200])
    return BeautifulSoup(html, 'html.parser'), html


def ids(soup):
    return [int(o['value']) for o in soup.select('#pf-lecturer option') if o['value'] != '0']


soup, html = page(student, a)
check('approved in current period only; sorted by name, deduplicated, no other group', ids(soup) == [valid, second_valid] and 'Giảng viên khác' not in html)
check('exact label/default and existing searchable select', 'Giảng viên mong muốn hướng dẫn' in html
      and soup.select_one('#pf-lecturer option[value="0"]').text == 'Chưa chọn' and soup.select_one('#pf-lecturer').has_attr('data-searchable-select'))
check('old out-of-period preference is warned and not selected', 'Lựa chọn đã lưu không còn hợp lệ' in html
      and not soup.select('#pf-lecturer option[selected]'))
check('GET does not rewrite legacy data', profile() == raw)
student.action('profile', 'student', a, preferred_lecturer=valid)
check('valid current preference persisted by period, legacy/other fields kept', profile()['preferred_lecturers_by_period'] == {str(a): valid, str(b): other}
      and profile()['preferred_lecturer'] == other and profile()['keywords'] == raw['keywords'])
for label, uid in [('no topic in period', head_id), ('only other period', other), ('pending', pending), ('rejected', rejected),
                   ('locked', locked), ('no quota', missing), ('zero quota', zero), ('not a lecturer', wrong_role), ('nonexistent', 2147483647)]:
    before = profile()
    student.action('profile', 'student', a, status=422, preferred_lecturer=uid, fields='Không được lưu')
    check('tampered POST rejected atomically: ' + label, profile() == before)
student.action('profile', 'student', a, status=422, **{'preferred_lecturer[]': [valid]})
student.action('profile', 'student', a, preferred_lecturer=0)
check('optional clear is scoped and preserves general preference', profile()['preferred_lecturers_by_period'][str(a)] == 0 and profile()['preferred_lecturer'] == other)
soup, html = page(student, b)
check('switching period changes list and selected choice', ids(soup) == [other] and int(soup.select_one('#pf-lecturer option[selected]')['value']) == other)
soup, html = page(student, empty)
check('no valid topics shows empty-period message', ids(soup) == [] and 'Hiện chưa có giảng viên có đề tài đủ điều kiện trong đợt này.' in html)
for pid, label in [(ended, 'expired active'), (future, 'before registration')]:
    before = profile()
    student.action('profile', 'student', pid, status=422, preferred_lecturer=0)
    check('preference cannot change: ' + label, profile() == before)
unrelated = period('UNRELATED')
student.action('profile', 'student', unrelated, status=422, preferred_lecturer=0)
unrelated_page, unrelated_html = page(student, unrelated)
check('explicit browsing unrelated period explains eligibility without granting writes',
      'Bạn chưa có tên trong danh sách sinh viên đủ điều kiện tham gia đợt này.' in unrelated_html
      and unrelated_page.select_one('#pf-lecturer').has_attr('disabled'))
sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,assignment_method,status,assigned_by) "
    f"VALUES({a},{student_id},{ta},{valid},'manual','published',{head_id})")
before = profile()
student.action('profile', 'student', a, status=422, preferred_lecturer=valid)
check('published assignment protects choice and history', profile() == before)
sql(f"UPDATE topic_assignments SET status='draft' WHERE period_id={a} AND student_id={student_id}")
# Previously valid choice becomes invalid after an actual status transition.
student.action('profile', 'student', b, preferred_lecturer=other)
sql(f"UPDATE topics SET status='rejected' WHERE id={tb}")
before = profile()
soup, html = page(student, b)
check('stale period preference retained but excluded with warning', profile() == before and not ids(soup) and 'Lựa chọn đã lưu không còn hợp lệ' in html)
student.action('profile', 'student', b, preferred_lecturer=0)
check('clearing stale preference affects no other period', profile()['preferred_lecturers_by_period'][str(a)] == 0)
# A student with no eligible list, wishes or assignments sees no arbitrary period/lecturer.
new_student = lecturer('Chưa tham gia', role='student')
new_name = sql(f"SELECT username FROM users WHERE id={new_student}")
outsider = Browser(new_name, 'Gv@12345')
soup, html = page(outsider)
check('no participating period: no arbitrary lecturers', not ids(soup) and 'Bạn chưa tham gia đợt đồ án nào' in html and soup.select_one('#pf-lecturer').has_attr('disabled'))
outsider.action('profile', 'student', a, status=422, preferred_lecturer=valid)

# Expired active periods used to allow creating/submitting/approving new topics.
payload = {'code':tag+'-LATE','name':'Đề tài quá hạn','description':'Phạm vi đầy đủ','type':'graduation_project','period_id':ended,'max_students':1}
code, _, _ = teacher.call('/topics', payload)
check('new proposal after end_date rejected via HTTP', code == 422 and sql(f"SELECT COUNT(*) FROM topics WHERE code='{tag}-LATE'") == '0')
code, _, _ = teacher.call('/topics/submit', {'id':ended_draft})
check('submitting old draft after deadline rejected', code == 422 and sql(f'SELECT status FROM topics WHERE id={ended_draft}') == 'draft')
code, _, _ = head.call('/topics/approve', {'id':ended_pending,'comments':'Không được duyệt quá hạn'})
check('approval after deadline rejected', code == 422 and sql(f'SELECT status FROM topics WHERE id={ended_pending}') == 'pending')
payload.update(code=tag+'-PREPARE',period_id=future)
code, _, _ = teacher.call('/topics', payload)
check('preparing proposal before registration starts is still allowed', code == 201)
print(f'{passed} PASS, 0 FAIL')
