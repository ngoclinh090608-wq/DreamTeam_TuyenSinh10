import os,re,html,http.cookiejar,urllib.request,urllib.parse,subprocess,sys
base=os.environ.get('BASE_URL','http://127.0.0.1:8080').rstrip('/')
name=os.environ.get('DB_NAME','');assert re.fullmatch(r'qa_dt_[a-z0-9_]+',name)
env=os.environ.copy();env['MYSQL_PWD']=env.get('DB_PASS','')
cmd=['mysql','-h',env.get('DB_HOST','127.0.0.1'),'-P',env.get('DB_PORT','3306'),'-u',env.get('DB_USER','root'),'--default-character-set=utf8mb4','-N',name]
q="SELECT t.soBaoDanh,t.ngaySinh FROM ThiSinh t JOIN BaiThi b ON b.maThiSinh=t.maThiSinh JOIN KetQuaChamThi g ON g.maBaiThi=b.maBaiThi WHERE t.soBaoDanh IS NOT NULL AND g.trangThaiCongBo='Đã công bố' LIMIT 1;"
if len(sys.argv) == 3:
    number,birth=sys.argv[1:]
else:
    fixture=subprocess.check_output([*cmd,'--batch'],input=q+'\n',encoding='utf-8',env=env).strip()
    assert fixture, 'Published QA fixture required for public score lookup'
    number,birth=fixture.split('\t')
c=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(path,data=None):
    r=c.open(base+path,None if data is None else urllib.parse.urlencode(data).encode());return r.read().decode(),r.url,r.headers
page,url,headers=request('/tra-cuu-diem/')
assert '/auth/login.php' not in url
home=request('/')[0]
nav=re.search(r'id="public-nav".*?</nav>',home,re.S)[0]
labels=[html.unescape(re.sub(r'<[^>]+>','',x)).strip() for x in re.findall(r'<a\b[^>]*>(.*?)</a>',nav,re.S)]
assert labels[4]=='Tra cứu điểm thi' and labels[5]=='Đăng nhập'
assert headers['Cache-Control']=='no-store'
token=html.unescape(re.search(r'name="csrf_token" value="([^"]+)"',page)[1])
form={'sbd':number,'ngaySinh':birth,'csrf_token':'bad'}
assert 'Phiên yêu cầu không hợp lệ' in request('/tra-cuu-diem/',form)[0]
form['csrf_token']=token
result,_,_=request('/tra-cuu-diem/',form)
assert '<th>Điểm</th>' in result and '<tbody>' in result
assert 'maThiSinh' not in result and 'maBaiThi' not in result
form['ngaySinh']='1900-01-01'
assert 'Không tìm thấy điểm đã công bố' in request('/tra-cuu-diem/',form)[0]
assert '/auth/login.php' in request('/results/')[1]
assert '/auth/login.php' in request('/aspirations/')[1]
print('PASS public HTTP: anonymous entry, cache, CSRF, verified lookup, wrong DOB and private routes')
