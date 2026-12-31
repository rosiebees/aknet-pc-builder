import subprocess,re,html,json,os,sys
from concurrent.futures import ThreadPoolExecutor
L=json.load(open('inputs/listing.json'))
known=set()
for l in open('inputs/store_rows.txt'):
    if l.strip(): a=json.loads(l); known.add(a[1])
todo=[]
for cat in ['cpu','cooler','board','gpu','case']:
    for pid,name,price,ins,url,btn in L[cat]:
        if ins and price>0 and pid not in known: todo.append((cat,pid,url))
done=json.load(open('inputs/pagespecs.json')) if os.path.exists('inputs/pagespecs.json') else {}
todo=[t for t in todo if str(t[1]) not in done]
print('to fetch',len(todo),flush=True)
def fetch(t):
    cat,pid,url=t
    for i in range(3):
        r=subprocess.run(['curl','-s','--max-time','90','-A','Mozilla/5.0','https://aknet.com.bd'+url],capture_output=True)
        h=r.stdout.decode('utf-8','ignore').replace('\n',' ')
        k=h.find('id="tab-specification"')
        if k>0 or len(h)>500000: break
    rows=[]
    if k>0:
        s=h[k:h.find('</table>',k)]
        for a,b in re.findall(r'<tr><td>(.*?)</td><td>(.*?)</td></tr>',s):
            rows.append([html.unescape(re.sub('<[^>]+>',' ',a)).strip(),html.unescape(re.sub('<[^>]+>',' ',b)).strip()])
    return str(pid),rows
n=0
with ThreadPoolExecutor(5) as ex:
    for pid,rows in ex.map(fetch,todo):
        done[pid]=rows; n+=1
        if n%25==0:
            json.dump(done,open('inputs/pagespecs.json','w'),ensure_ascii=False); print(n,flush=True)
json.dump(done,open('inputs/pagespecs.json','w'),ensure_ascii=False); print('DONE',n,flush=True)
