import subprocess,re,html,json,time
def get(url):
    for i in range(3):
        r=subprocess.run(['curl','-s','--max-time','60','-A','Mozilla/5.0',url],capture_output=True)
        if r.returncode==0 and len(r.stdout)>10000: return r.stdout.decode('utf-8','ignore').replace('\n',' ')
        time.sleep(3)
    return ''
CATS={'cpu':['/component/processor'],'cooler':['/component/cpu-cooler'],'board':['/component/motherboard'],'ram':['/component/ram-desktop'],
 'storage':['/component/ssd','/server-and-storage/enterprise-hdd'],'gpu':['/component/graphics-card'],'psu':['/component/power-supply'],
 'case':['/component/casing','/gaming/gaming-casing'],'fans':['/component/casing-cooler'],'monitor':['/monitor/all-monitor'],
 'keyboard':['/accessories/pc-accessories/keyboard','/gaming/gaming-keyboard'],'mouse':['/accessories/pc-accessories/mouse','/gaming/gaming-mouse'],
 'speaker':['/audio/Speaker%20'],'webcam':['/accessories/pc-accessories/Accessories-Webcam']}
out={}
for cat,paths in CATS.items():
    items={}
    for path in paths:
        page=1
        while page<20:
            h=get(f'https://aknet.com.bd{path}?limit=100&page={page}')
            i=h.find('class="main-products'); 
            if i<0: break
            main=h[i:]; j=main.find('pagination-results'); main=main[:j] if j>0 else main
            blocks=re.split(r'<div\s+class="product-layout',main)[1:]
            for b in blocks:
                cls=b[:b.find('"')]; pid=re.search(r'data-product-id="(\d+)"',b)
                nm=re.search(r'class="name">\s*<a href="([^"]+)"[^>]*>(.*?)</a>',b,re.S)
                if not pid or not nm: continue
                pr=re.search(r'class="price-new">([^<]*)',b) or re.search(r'class="price-normal">([^<]*)',b)
                price=int(re.sub(r'[^\d]','',html.unescape(pr.group(1))) or 0) if pr else 0
                btn=re.search(r'class="btn btn-cart"[^>]*aria-label="([^"]*)"',b)
                items[int(pid.group(1))]=[int(pid.group(1)),html.unescape(re.sub('<[^>]+>','',nm.group(2))).strip(),price,0 if 'out-of-stock' in cls else 1,nm.group(1).replace('https://aknet.com.bd','').split('?')[0],btn.group(1) if btn else '']
            tot=re.search(r'Showing \d+ to (\d+) of (\d+)',h)
            if not tot or int(tot.group(1))>=int(tot.group(2)): break
            page+=1
    out[cat]=list(items.values())
    print(cat,len(out[cat]),'instock',sum(1 for x in out[cat] if x[3]),'priced',sum(1 for x in out[cat] if x[2]>0),flush=True)
json.dump(out,open('inputs/listing.json','w'),ensure_ascii=False)
print('DONE')
