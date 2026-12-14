"""Registration reasons and add/remove/reorder boundaries through the existing HTTP workflow."""
from pathlib import Path
import uuid
import json
import sys
from bs4 import BeautifulSoup

helpers = {'__file__': __file__}
source=(Path(__file__).parent/'test_preferred_lecturer_http.py').read_text(encoding='utf-8')
exec(compile(source.split("tag = 'PREF-'")[0], 'preferred_http_helpers', 'exec'), helpers)
sql, Browser = helpers['sql'], helpers['Browser']
sys.stdout.reconfigure(encoding='utf-8')
tag='REG-'+uuid.uuid4().hex[:8];passed=0


def check(label,ok):
    global passed
    assert ok,'FAIL '+label
    passed+=1;print('PASS '+label,flush=True)


student=Browser('sv001','Sv@12345')
sid=int(sql("SELECT id FROM users WHERE username='sv001'"));lid=int(sql("SELECT id FROM users WHERE username='gv001'"));head=int(sql("SELECT id FROM users WHERE username='tbm001'"))


def period(label,start=-1,end=7,status='active',eligible=True):
    pid=int(sql(f"INSERT INTO internship_periods(code,name,type,start_date,end_date,status) VALUES('{tag}-{label}','{tag}-{label}','graduation_project',CURDATE()+INTERVAL {start} DAY,CURDATE()+INTERVAL {end} DAY,'{status}'); SELECT LAST_INSERT_ID()"))
    if eligible:sql(f'INSERT INTO project_eligible_students(period_id,student_id) VALUES({pid},{sid})')
    sql(f'INSERT INTO project_supervisor_quotas(period_id,lecturer_id,slots) VALUES({pid},{lid},5)')
    return pid


def topic(pid,label,status='approved'):
    tid=int(sql(f"INSERT INTO topics(code,name,description,type,period_id,proposer_id,status,max_students) VALUES('{tag}-{label}','Đề tài {label}','Mô tả rõ ràng','graduation_project',{pid},{lid},'{status}',3); SELECT LAST_INSERT_ID()"))
    sql(f"INSERT INTO project_topic_details(topic_id,supervisor_id,fields) VALUES({tid},{lid},'{{}}')")
    return tid


def html(pid,tid=None):
    path=f'/project-matching?period_id={pid}' if tid is None else f'/topics/detail?id={tid}'
    with student.opener.open(helpers['helpers']['base']+path,timeout=30) as response:
        return response.read().decode('utf-8')


open_period=period('OPEN');topics=[topic(open_period,str(i)) for i in range(1,5)]
pending=topic(open_period,'PENDING','pending')
no_list=period('NO-LIST',eligible=False);no_list_topic=topic(no_list,'NO-LIST')
future=period('FUTURE',start=2);expired=period('EXPIRED',start=-10,end=-1);closed=period('CLOSED',status='closed')
cases=[(no_list,'Bạn chưa có tên trong danh sách sinh viên đủ điều kiện tham gia đợt này.'),
       (future,'Đợt chưa mở đăng ký nguyện vọng.'),(expired,'Đã hết thời gian đăng ký nguyện vọng.'),(closed,'Đợt đã kết thúc.')]
for pid,message in cases:
    body=html(pid)
    check('specific visible reason: '+message,message in body and 'data-pick-topic=' not in body)
    code,body,_=student.call('/project-matching',{'action':'choices','mode':'student','period_id':pid,'wish_1':topics[0]})
    check('same reason enforced by backend: '+message,code==422 and message in json.loads(body)['error'])
body=html(open_period)
check('eligible student sees existing wish form and clear add action','id="project-choices"' in body and 'Thêm nguyện vọng' in body)
check('topic detail links to the existing registration form','Thêm nguyện vọng' in html(open_period,topics[0]))
check('topic detail explains missing eligibility',cases[0][1] in html(no_list,no_list_topic))
student.action('choices','student',open_period,wish_1=topics[0],wish_2=topics[1],wish_3=topics[2])
body=html(open_period);soup=BeautifulSoup(body,'html.parser')
check('three wishes show registered labels and block only adding a fourth',len([b for b in soup.select('[data-pick-topic]') if 'Đã đăng ký' in b.text])==3
      and soup.select_one(f'[data-pick-topic="{topics[3]}"]').has_attr('disabled') and soup.select_one('#project-choices') is not None)
stamp=sql(f'SELECT created_at FROM topic_wishes WHERE period_id={open_period} AND student_id={sid} AND topic_id={topics[0]}')
student.action('choices','student',open_period,wish_1=topics[2],wish_2=topics[0],wish_3=topics[1])
check('reordering preserves original registration time',stamp==sql(f'SELECT created_at FROM topic_wishes WHERE period_id={open_period} AND student_id={sid} AND topic_id={topics[0]}'))
before=sql(f'SELECT topic_id,priority FROM topic_wishes WHERE period_id={open_period} AND student_id={sid} ORDER BY priority')
for label,fields in [('duplicate',{'wish_1':topics[0],'wish_2':topics[0]}),('gap',{'wish_2':topics[0]}),
                     ('pending topic',{'wish_1':pending}),('other period',{'wish_1':no_list_topic})]:
    student.action('choices','student',open_period,status=422,**fields)
    check('invalid '+label+' does not overwrite saved wishes',before==sql(f'SELECT topic_id,priority FROM topic_wishes WHERE period_id={open_period} AND student_id={sid} ORDER BY priority'))
student.action('choices','student',open_period,wish_1=topics[0],wish_2=topics[1])
check('remove one wish and keep consecutive priorities',sql(f'SELECT COUNT(*) FROM topic_wishes WHERE period_id={open_period} AND student_id={sid}')=='2')
student.action('choices','student',open_period)
check('clear all wishes uses same form without a duplicate workflow',sql(f'SELECT COUNT(*) FROM topic_wishes WHERE period_id={open_period} AND student_id={sid}')=='0')
student.action('choices','student',open_period,wish_1=topics[0])
sql(f"INSERT INTO topic_assignments(period_id,student_id,topic_id,lecturer_id,status,assignment_method,assigned_by) VALUES({open_period},{sid},{topics[0]},{lid},'published','manual',{head})")
student.action('choices','student',open_period,status=422,wish_1=topics[1])
check('published assignment blocks edit with a precise reason','Bạn đã được phân công đề tài' in html(open_period)
      and sql(f'SELECT topic_id FROM topic_wishes WHERE period_id={open_period} AND student_id={sid}')==str(topics[0]))
print(f'{passed} PASS, 0 FAIL')
