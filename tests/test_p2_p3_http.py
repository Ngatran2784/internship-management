"""P2/P3 regression checks; clone an existing DB, never seed the primary database."""
import http.cookiejar
import json
import os
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
import uuid
from pathlib import Path

DB = os.environ['INTERNSHIP_TEST_DB']
BASE = os.environ['INTERNSHIP_TEST_URL'].rstrip('/')
assert re.fullmatch(r'internship_roles_[a-z0-9_]+', DB)
assert urllib.parse.urlsplit(BASE).hostname in {'localhost', '127.0.0.1'}
MYSQL = os.environ.get('INTERNSHIP_TEST_MYSQL', 'C:/xampp/mysql/bin/mysql.exe')
PASSWORDS = {role: os.environ[f'INTERNSHIP_TEST_PASSWORD_{role.upper()}']
             for role in ['admin', 'head', 'lecturer', 'student', 'enterprise']}


def sql(query):
    return subprocess.check_output([MYSQL, '-h', '127.0.0.1', '-u', 'root', '-BN',
        '--default-character-set=utf8mb4', DB, '-e', query], encoding='utf-8').strip()


def check(label, condition):
    assert condition, label
    print('PASS ' + label, flush=True)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Account:
    def __init__(self, username, password, remember=False):
        self.cookies = http.cookiejar.CookieJar()
        self.client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies), NoRedirect())
        body = self.call('/login')[1]
        self.csrf = re.search(r'name="_csrf"\s+value="([^"]+)"', body)[1]
        code, _, _ = self.call('/login', {'username': username, 'password': password, 'remember': int(remember)})
        check('login ' + username, code == 302)
        self.csrf = re.search(r'name="_csrf"\s+value="([^"]+)"', self.call('/profile')[1])[1]

    def call(self, path, fields=None):
        data = urllib.parse.urlencode({'_csrf': getattr(self, 'csrf', ''), **fields}, doseq=True).encode() if fields is not None else None
        try:
            response = self.client.open(urllib.request.Request(BASE + path, data=data), timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode('utf-8', 'replace'), response.headers


def selected(body):
    select = re.search(r'<select\b[^>]*name="period_id"[^>]*>(.*?)</select>', body, re.S)[1]
    return int(re.search(r'<option\s+value="(\d+)"\s+selected', select)[1])


tag = 'P23-' + uuid.uuid4().hex[:8]
ids = {name: int(sql(f"SELECT id FROM users WHERE username='{name}'")) for name in ['admin', 'tbm001', 'gv001', 'sv001', 'dn001', 'admin_sv']}
admin = Account('admin', PASSWORDS['admin'])
head = Account('tbm001', PASSWORDS['head'])
lecturer = Account('gv001', PASSWORDS['lecturer'])
student = Account('sv001', PASSWORDS['student'])
enterprise = Account('dn001', PASSWORDS['enterprise'])


def period(label, kind='internship', status='active', start=-2):
    pid = int(sql(f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) "
        f"VALUES('{tag}-{label}','{tag}-{label}','{kind}',CURDATE()+INTERVAL {start} DAY,CURDATE()+INTERVAL 30 DAY,'{status}'); SELECT LAST_INSERT_ID()"))
    # Sinh viên kiểm thử nằm trong danh sách đủ điều kiện do Trưởng bộ môn xác nhận (điều kiện bắt buộc để đăng ký).
    sql(f"INSERT INTO project_eligible_students(period_id,student_id,confirmed_by,confirmed_at) VALUES({pid},{ids['sv001']},{ids['tbm001']},NOW())")
    return pid


def topic(label, pid, kind='internship'):
    return int(sql(f"INSERT INTO topics(code,name,type,period_id,proposer_id,status,max_students) "
        f"VALUES('{tag}-{label}','{tag}-{label}','{kind}',{pid},{ids['gv001']},'approved',5); SELECT LAST_INSERT_ID()"))


wishes_period = period('WISHES', start=-4)
related = period('RELATED', start=0)
unrelated = period('UNRELATED', start=5)
draft = period('DRAFT', status='draft', start=10)
project = period('PROJECT', kind='graduation_project', start=0)
project_unrelated = period('PROJECT-OTHER', kind='graduation_project', start=6)
project_draft = period('PROJECT-DRAFT', kind='graduation_project', status='draft', start=11)
related_topic = topic('RELATED-TOPIC', related)
draft_topic = topic('DRAFT-TOPIC', draft)
project_topic = topic('PROJECT-TOPIC', project, 'graduation_project')
sql(f"INSERT INTO project_topic_details(topic_id,supervisor_id,fields) VALUES({project_topic},{ids['gv001']},'{{}}')")
sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status) "
    f"VALUES({related},{ids['admin_sv']},{related_topic},{ids['gv001']},'published')")
sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status) "
    f"VALUES({project},{ids['admin_sv']},{project_topic},{ids['gv001']},'published')")
topics = [topic('WISH-' + str(i), wishes_period) for i in range(1, 4)]

check('lecturer dashboard selects assigned period instead of newer unrelated period', selected(lecturer.call('/dashboard')[1]) in {related, project})
check('lecturer student list selects assigned period', selected(lecturer.call('/assignments/my-students')[1]) in {related, project})
check('lecturer project page selects own supervised period', selected(lecturer.call('/project-matching?mode=lecturer')[1]) == project)
check('explicit visible period selection is respected', selected(lecturer.call(f'/dashboard?period_id={unrelated}')[1]) == unrelated)
for name, actor in [('lecturer', lecturer), ('student', student), ('enterprise', enterprise)]:
    body = actor.call(f'/dashboard?period_id={draft}')[1]
    check(name + ' cannot see draft periods on dashboard or select one by ID', f'{tag}-DRAFT' not in body and f'{tag}-PROJECT-DRAFT' not in body)
    check(name + ' topic list excludes draft period and its topic', f'{tag}-DRAFT' not in actor.call('/topics')[1])
for name, actor in [('admin', admin), ('department head', head)]:
    check(name + ' retains access to draft period', selected(actor.call(f'/dashboard?period_id={draft}')[1]) == draft)
check('lecturer direct draft topic denied', lecturer.call(f'/topics/detail?id={draft_topic}')[0] == 403)
check('lecturer direct draft assignment period denied', lecturer.call(f'/assignments/my-students?period_id={draft}')[0] == 404)
check('student direct draft project denied', student.call(f'/project-matching?period_id={project_draft}')[0] == 404)
check('lecturer draft statistics denied', lecturer.call(f'/statistics/data?report=topics&period_id={draft}')[0] == 403)
check('lecturer statistics excludes draft metadata', tag + '-DRAFT' not in lecturer.call('/statistics')[1])

# Read a legacy gap; viewing must never normalize existing records.
sql(f"INSERT INTO topic_wishes(student_id,topic_id,period_id,priority,note) VALUES({ids['sv001']},{topics[1]},{wishes_period},2,'legacy note')")


def wishes():
    return sql(f"SELECT CONCAT(id,':',topic_id,':',priority,':',COALESCE(note,'')) FROM topic_wishes WHERE period_id={wishes_period} AND student_id={ids['sv001']} ORDER BY priority")


before = wishes()
check('legacy gap shows warning on list', 'Dữ liệu nguyện vọng cũ bị thiếu thứ tự' in student.call('/wishes')[1])
check('legacy gap shows warning on form', 'Dữ liệu nguyện vọng cũ bị thiếu thứ tự' in student.call(f'/wishes/create?period_id={wishes_period}')[1])
check('reading legacy gaps does not rewrite data', before == wishes())
for fields in [{'topic_id_2': topics[1]}, {'topic_id_1': topics[0], 'topic_id_3': topics[2]},
               {'wishes[0][topic_id]': topics[1], 'wishes[0][priority]': 2}]:
    student.call('/wishes/save', {'period_id': wishes_period, **fields})
    check('server rejects a missing priority and preserves existing wishes', before == wishes())
student.call('/wishes/save', {'period_id': wishes_period, **{f'topic_id_{i+1}': t for i, t in enumerate(topics)}})
check('explicit save accepts consecutive priorities', sql(f"SELECT GROUP_CONCAT(priority ORDER BY priority) FROM topic_wishes WHERE period_id={wishes_period} AND student_id={ids['sv001']}") == '1,2,3')

# Keep this editable fixture for browser confirmation/cancellation and reordering checks.
fixture = {'db': DB, 'base': BASE, 'wish_period': wishes_period, 'topics': topics, 'tag': tag}
if os.environ.get('INTERNSHIP_AUDIT_DIR'):
    Path(os.environ['INTERNSHIP_AUDIT_DIR'], 'p2-browser-fixture.json').write_text(json.dumps(fixture), encoding='utf-8')

remembered = Account('sv001', PASSWORDS['student'], remember=True)
check('unsupported remember field creates no persistent authentication cookie', all(cookie.discard for cookie in remembered.cookies))
check('regular login also uses session cookies', all(cookie.discard for cookie in student.cookies))
