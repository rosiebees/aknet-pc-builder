import json,re,collections
L=json.load(open('inputs/listing.json')); PS=json.load(open('inputs/pagespecs.json'))
old={}
for l in open('inputs/store_rows.txt'):
    if l.strip(): a=json.loads(l); old[a[1]]=a
ms=json.load(open('inputs/merged.json'))
CM={};GM={};BM={}
for c in ms['cases']:
    if c[2]!='':
        for i in c[0].split(','): CM[int(i)]=round(float(c[2]))
for g in ms['gpus']: GM[int(g[0])]=[round(float(g[2])),1 if g[3]=='yes' else 0]
import csv
for r in csv.DictReader(open('inputs/gpu_from_db.tsv'),delimiter='\t'): GM.setdefault(int(r['product_id']),[round(float(r['length_mm'])),None])
for b in ms['boards']:
    for i in b[0].split(','): BM[int(i)]=1 if b[3]=='Yes' else 0
CM[3928]=420;CM[3960]=420
def rows(pid): return PS.get(str(pid),[])
def rowv(pid,*keys):
    for a,b in rows(pid):
        if a.lower() in [k.lower() for k in keys]: return b
    return ''
def alltext(pid): return ' | '.join(a+': '+b for a,b in rows(pid))
num=lambda s:int(re.sub(r'\D','',s) or 0)
FFB={'ITX':1,'mATX':2,'ATX':4,'EATX':8}
def fflist(t):
    t=' '+t.upper().replace('MICRO-ATX','MATX').replace('MICRO ATX','MATX').replace('M-ATX','MATX').replace('MINI-ITX','ITX').replace('MINI ITX','ITX').replace('MIN-ITX','ITX').replace('E-ATX','EATX').replace('E ATX','EATX').replace('EXTENDED ATX','EATX')+' '
    o=set()
    if 'ITX' in t: o.add('ITX')
    if 'MATX' in t or re.search(r'\bM ?ATX\b',t): o.add('mATX')
    if re.search(r'(?<![ME])ATX\b',t.replace('MATX',' ').replace('EATX',' ')): o.add('ATX')
    if 'EATX' in t or 'SSI' in t: o.add('EATX')
    return o
def mask(fs):
    m=sum(FFB[f] for f in fs)
    if m&8: m|=7
    if m&4: m|=3
    if m&2: m|=1
    return m
OUT=collections.defaultdict(list); stats=collections.Counter()
def base(r): pid,name,price,ins,url,btn=r; st=2 if price==0 else (0 if ins else 1); return pid,name.strip(),price,st  # st: 0 in stock, 1 out of stock, 2 call/upcoming
# ---------------- CPU
def cpu_sock(n,t):
    m=re.search(r'Socket[^|]*?(AM[45]|sTR5|sTRX4|SP6|LGA ?\d{4}|FM2\+?)',t,re.I)
    if m: return m.group(1).replace(' ','').upper().replace('STR5','sTR5').replace('STRX4','sTRX4')
    if re.search(r'Ultra [3579] \d{3}',n): return 'LGA1851'
    if re.search(r'Threadripper',n,re.I): return 'sTR5'
    m=re.search(r'i[3579][- ](\d{4,5})',n,re.I)
    if m:
        g=m.group(1); gen=int(g[:2]) if len(g)==5 else int(g[0])
        return 'LGA1700' if gen>=12 else 'LGA1200' if gen>=10 else 'LGA1151' if gen>=6 else 'LGA1150'
    m=re.search(r'(Pentium|Celeron)[^\d]*G?(\d{4})',n,re.I)
    if m: d=int(m.group(2)); return 'LGA1700' if d>=7000 else 'LGA1200' if d>=6000 else 'LGA1151'
    m=re.search(r'Ryzen [3579] (?:PRO )?(\d{4})',n,re.I)
    if m: return 'AM5' if int(m.group(1))>=7000 else 'AM4'
    if re.search(r'Athlon',n,re.I): return 'AM4'
    return ''
for r in L['cpu']:
    pid,n,price,st=base(r); t=alltext(pid)
    sock=cpu_sock(n,t)
    cores=0
    for k in ['Cores','Number of CPU Cores','# of Cores','Total Cores','CPU Cores']:
        v=rowv(pid,k)
        if v and re.match(r'\s*\d',v): cores=int(re.match(r'\s*(\d+)',v).group(1));break
    mcc=re.search(r'CPU Cores\s*:?\s*(\d+)',rowv(pid,'Cores'))
    if mcc: cores=int(mcc.group(1))
    if not cores:
        m=re.search(r'Cores?:\s*(\d+)',t,re.I) or re.search(r'(\d+)\s*Cores?\b',n+' '+t,re.I)
        if m: cores=int(m.group(1))
    w=0
    for k in ['Default TDP','TDP','Processor Base Power','Thermal Design Power','Base Power']:
        v=rowv(pid,k); m=re.search(r'(\d{2,3})\s*W',v)
        if m: w=int(m.group(1));break
    if not w:
        m=re.search(r'(?:TDP|Base Power)[^|]*?(\d{2,3})\s*W',t,re.I)
        if m: w=int(m.group(1))
    boost=0
    for k in ['Maximum Turbo Frequency','Max. Boost Clock','Max Turbo Frequency','Max Boost Clock','Clock Speed','Max Dynamic Frequency']:
        m=re.search(r'(\d\.\d+)\s*GHz',rowv(pid,k)+' ',re.I)
        if m: boost=max(boost,float(m.group(1)))
    if not boost:
        g=[float(x) for x in re.findall(r'(\d\.\d+)\s*GHz',t,re.I)]; boost=max(g) if g else 0
    pg=rowv(pid,'Processor Graphics','Integrated Graphics','Graphics Model','Processor Graphics ‡')
    if re.search(r'\d{4,5}K?F\b|\bF\b|\d{4}F\b',n) or re.search(r'none|n/a|discrete graphics',pg,re.I): ig=0
    elif re.search(r'Ryzen [3579] \d{4}G',n,re.I) or re.search(r'Radeon|Vega|UHD|Iris|Intel Graphics|Arc',pg+' '+n,re.I): ig=1
    elif re.search(r'Ryzen [3579] [1-5]\d{3}(?!G)',n,re.I) or 'Threadripper' in n: ig=0
    else: ig=1 if sock in('LGA1700','LGA1851','LGA1200','LGA1151') else (1 if sock=='AM5' else 0)
    perf=min(100,round(cores*(boost or 4.0)*1.6)) if cores else 0
    stats['cpu']+=1; stats['cpu_nosock']+=not sock; stats['cpu_nocores']+=not cores; stats['cpu_now']+=not w
    OUT['cpu'].append([pid,n,price,st,sock,cores,w,ig,perf,boost])
# ---------------- cooler
for r in L['cooler']:
    pid,n,price,st=base(r); t=alltext(pid); txt=n+' | '+t
    if re.search(r'thermal paste|thermal pad|bracket|mounting kit|contact frame|fan hub|controller only',n,re.I): continue
    rad=re.search(r'\b(120|240|280|360|420)\s*mm?\b',n)
    aio=bool(re.search(r'liquid|aio|all-in-one|water',n,re.I))
    kind='aio' if aio else 'dual' if re.search(r'dual[- ]tower|twin[- ]tower|dual tower|D15|AG620|AK620|AK700|PA120|Phantom Spirit',n,re.I) else 'low' if re.search(r'low[- ]profile|top[- ]flow|L9|stock|box cooler',n,re.I) else 'tower'
    cap=0
    m=re.search(r'TDP[^|0-9]{0,20}(\d{2,3})\s*W',txt,re.I) or re.search(r'(\d{3})\s*W\s*TDP',txt,re.I)
    if m: cap=int(m.group(1))
    socks=set(re.findall(r'(AM5|AM4|LGA ?1851|LGA ?1700|LGA ?1200|LGA ?115[0-5Xx]|LGA ?2066|LGA ?4677|sTR5|TR4|sTRX4)',(rowv(pid,'Intel')+' '+rowv(pid,'AMD')+' '+rowv(pid,'CPU Socket')+' '+rowv(pid,'Compatibility')+' '+rowv(pid,'Socket')+' '+t),re.I))
    socks={s.upper().replace(' ','').replace('STR5','sTR5') for s in socks}
    if any(s.startswith('LGA115') for s in socks): socks|={'LGA1150','LGA1151','LGA1155'}
    if 'LGA1700' in socks: socks.add('LGA1851')
    if 'AM4' in socks: socks.add('AM5')
    rgb=1 if re.search(r'RGB',n) else 0
    stats['cooler']+=1; stats['cooler_cap']+=bool(cap); stats['cooler_socks']+=bool(socks)
    OUT['cooler'].append([pid,n,price,st,kind,int(rad.group(1)) if (rad and aio) else 0,cap,sorted(socks),rgb])
# ---------------- board
for r in L['board']:
    pid,n,price,st=base(r); t=alltext(pid)
    if pid in old:
        a=old[pid]
        if a[4]=='onboard': continue
        ff={2183:'EATX',2233:'mATX',2842:'mATX'}.get(pid,a[6]); OUT['board'].append([pid,n,price,st,a[4],a[5],ff,a[7],a[8]]); stats['board_old']+=1; continue
    txt=n+' | '+t
    sock=''
    for re_,s in [(r'LGA\s?1851|Z890|B860|H810|W880',"LGA1851"),(r'LGA\s?1700|Z790|B760|H610|B660|H770|Z690|W680',"LGA1700"),(r'LGA\s?1200|H510|B560|H470|B460|Z490|Z590|H410|Q570|W480',"LGA1200"),(r'LGA\s?1151|H110|B250|H310|B360|H370|Z390|B365|Z370|H270|B150|H170|Z170',"LGA1151"),(r'LGA\s?1155|\bH61\b|H61M|B75|H77|Z77',"LGA1155"),(r'LGA\s?1150|\bH81\b|H81M|B85|H97|Z97',"LGA1150"),(r'AM5|X870|B850|B840|B650|A620|X670',"AM5"),(r'AM4|B550|A520|B450|X570|X370|A320|B350|X470',"AM4"),(r'sTR5|TRX50|WRX90',"sTR5"),(r'LGA\s?2066|X299',"LGA2066"),(r'N100|N200|J4125|J1900',"onboard")]:
        if re.search(re_,txt,re.I): sock=s;break
    ffv=rowv(pid,'Form Factor')+' '+n
    fs=fflist(ffv); ff='EATX' if 'EATX' in fs else 'ITX' if ('ITX' in fs and not fs&{'mATX','ATX'}) else 'mATX' if ('mATX' in fs or re.search(r'\d{2,4}M[- ]',n.upper())) else 'ATX'
    mem=rowv(pid,'Supported Memory','Maximum Memory','Memory','Slots')+' '+n+' '+t
    ram='DDR5' if re.search(r'DDR5',mem,re.I) else 'DDR4' if re.search(r'DDR4|\bD4\b',mem,re.I) else 'DDR3' if re.search('DDR3',mem,re.I) else ('DDR5' if sock in('AM5','LGA1851','sTR5') else 'DDR4' if sock in('AM4','LGA1200','LGA1151') else 'DDR3' if sock in ('LGA1155','LGA1150') else '')
    m=re.search(r'(\d)\s*x\s*DIMM',mem,re.I) or re.search(r'(\d)\s*(?:x\s*)?(?:DDR\d\s*)?DIMM',mem,re.I)
    dimms=int(m.group(1)) if m else (2 if ff=='ITX' else 4)
    if dimms not in (1,2,4,8): dimms=2 if ff=='ITX' else 4
    if sock=='onboard': continue
    rgb=BM.get(pid,0)
    stats['board_new']+=1; stats['board_nosock']+=not sock
    OUT['board'].append([pid,n,price,st,sock,ram,ff,dimms,rgb])
# ---------------- GPU
REF={'5090':[575,28,512],'5080':[360,30,256],'5070ti':[300,28,256],'5070':[250,28,192],'5060ti':[180,28,128],'5060':[145,28,128],'5050':[130,20,128],'4080':[320,23,256],'3060ti':[200,14,256],'9060xt':[160,20,128],'9050':[92,18,128],'gt730':[38,5,64],'gt710':[19,5,64],'6500xt':[113,18,64],'rx580':[185,8,256],'gt1030':[0,0,64],'gt240':[69,3.4,128],'gt610':[29,1.8,64],'r7350':[55,4.5,128],'rx550':[50,7,128],'3060':[170,0,192],'a310':[75,15.5,64],'a380':[75,15.5,96],'9070xt':[304,20,256],'9070gre':[220,18,192],'9070':[220,20,256],'7700xt':[245,18,192],'3050_6':[70,0,0],'3050':[130,0,0]}
CHIPS=[('5090',r'RTX\s*5090'),('5080',r'RTX\s*5080'),('5070ti',r'RTX\s*5070\s*Ti'),('5070',r'RTX\s*5070'),('5060ti',r'RTX\s*5060\s*Ti'),('5060',r'RTX\s*5060'),('5050',r'RTX\s*5050'),('4080',r'RTX\s*4080'),('3060ti',r'RTX\s*3060\s*Ti'),('9060xt',r'RX\s*9060\s*XT'),('9050',r'RX\s*9050'),('gt730',r'GT\s*730'),('gt710',r'GT\s*710'),('6500xt',r'RX\s*6500\s*XT'),('rx580',r'RX\s*580'),('gt1030',r'GT\s*1030'),('gt240',r'GT\s*240'),('gt610',r'GT\s*610'),('r7350',r'R7\s*350'),('rx550',r'RX\s*550'),('3060',r'RTX\s*3060(?!\s*Ti)'),('a310',r'A310'),('a380',r'A380'),('9070xt',r'RX\s*9070\s*XT'),('9070gre',r'RX\s*9070\s*GRE'),('9070',r'RX\s*9070'),('7700xt',r'RX\s*7700\s*XT'),('3050_6',r'RTX\s*3050.{0,12}6\s*GB'),('3050',r'RTX\s*3050')]
def mm_of(s):
    s=s.replace(',','.')
    m=re.search(r'(\d{2,3}(?:\.\d+)?)\s*(?:x|×|\*)\s*\d',s)
    if m:
        v=float(m.group(1)); unit='inch' if re.search(r'inch|"|in\b',s,re.I) and v<20 else 'cm' if re.search(r'\bcm\b',s,re.I) else 'mm'
        return round(v*25.4) if unit=='inch' else round(v*10) if unit=='cm' else round(v)
    m=re.search(r'(?:Length|L)[^0-9]{0,6}(\d{2,3}(?:\.\d+)?)\s*mm',s,re.I)
    return round(float(m.group(1))) if m else 0
for r in L['gpu']:
    pid,n,price,st=base(r); t=alltext(pid)
    if re.search(r'riser|bracket|holder|support|cable|vertical mount',n,re.I): continue
    if pid in old:
        a=list(old[pid]); a[9]=3 if pid==2902 else a[9]; OUT['gpu'].append([pid,n,price,st]+a[4:11]); stats['gpu_old']+=1; continue
    chip=next((k for k,re_ in CHIPS if re.search(re_,n,re.I)),'')
    mm=GM.get(pid,[0])[0] or mm_of(rowv(pid,'Dimensions','Size','Card Size','Dimension')) 
    bus=num((re.search(r'(\d{2,4})\s*-?\s*bit',rowv(pid,'Memory Interface','Memory Bus','Bus Width')+' '+t,re.I) or [None,'0'])[1])
    g=re.search(r'(\d{1,2}(?:\.\d+)?)\s*Gbps',rowv(pid,'Memory Clock','Memory Speed','Effective Memory Clock')+' '+t,re.I)
    gbps=float(g.group(1)) if g else 0
    if not gbps:
        mc=re.search(r'(\d{4,5})\s*MHz',rowv(pid,'Memory Clock'),re.I)
        if mc: gbps=round(int(mc.group(1))/1000,1)
    vr=re.search(r'(\d{1,2})\s*GB',n) or re.search(r'(\d{1,2})\s*GB',rowv(pid,'Video Memory','Memory Size','Memory'))
    vram=int(vr.group(1)) if vr else 0
    w=0
    for k in ['Consumption','TDP','Power Consumption','Total Graphics Power','Board Power','Graphics Card Power']:
        m=re.search(r'(\d{2,3})\s*W',rowv(pid,k))
        if m: w=int(m.group(1));break
    ref=REF.get(chip)
    if ref:
        w=w or ref[0]; gbps=gbps or ref[1]; bus=bus or ref[2]
    N=n.upper(); fans=1 if 'SINGLE FAN' in N else 3 if re.search('TRIPLE|ROG|PROART|EPIC-X|ASTRAL|PRIME|TUF',N) else 0 if re.search(r'-SL-|PASSIVE|GT\s?7[13]0',N) else 2
    rgb=GM.get(pid,[0,None])[1]
    if rgb is None: rgb=1 if re.search(r'RGB|ROG STRIX|ROG ASTRAL',N) else 0
    stats['gpu_new']+=1; stats['gpu_nomm']+=not mm; stats['gpu_now']+=not w; stats['gpu_nobw']+=not(bus and gbps)
    OUT['gpu'].append([pid,n,price,st,mm,gbps,bus,vram,w,fans,rgb])
# ---------------- case
for r in L['case']:
    pid,n,price,st=base(r); t=alltext(pid)
    if re.search(r'fan|riser|bracket|stand|psu cover',n,re.I) and not re.search(r'casing|case|tower|chassis',n,re.I): continue
    if pid in old:
        a=old[pid]; OUT['case'].append([pid,n,price,st]+a[4:11]); stats['case_old']+=1; continue
    ms_=rowv(pid,'Motherboard Support','Motherboard Type','Form Factor','Type')+' '+n
    fs=fflist(ms_); unk=0
    if not fs:
        if re.search(r'full tower|super tower',n,re.I): fs={'EATX'}
        elif re.search(r'mid[- ]?tower|atx',n,re.I): fs={'ATX'}
        else: fs={'mATX'}; unk=1
    m_=mask(fs); fits=[f for f,b in FFB.items() if m_&b]
    nm=n.upper()+' '+rowv(pid,'Type').upper()
    typ='itx' if fits==['ITX'] else 'matx' if 'ATX' not in fits else ('full' if ('EATX' in fits and re.search(r'FULL|SUPER',nm)) else 'mid')
    mx=CM.get(pid,0)
    if not mx:
        v=rowv(pid,'Maximum Graphics Card Length','VGA Length Limitation','Maximum GPU Length','Graphics Card Length','GPU Length')
        ns=[int(float(x)) for x in re.findall(r'(\d{3}(?:\.\d)?)\s*mm',v)]
        mx=max(ns) if ns else 0
    fn=rowv(pid,'Pre- Installed Fans','Pre-installed Fans','Fans Included','Included Fans')
    fc=sum(int(x) for x in re.findall(r'(\d)\s*(?:x|pcs|×)',fn,re.I))
    fans=3 if fc>=3 else 1 if fc>=1 else 0
    rgb=1 if re.search('RGB',n+' '+fn) else 0
    stats['case_new']+=1; stats['case_nomx']+=not mx
    OUT['case'].append([pid,n,price,st,typ,m_,mx,fans,rgb,0,unk])
# ---------------- RAM
for r in L['ram']:
    pid,n,price,st=base(r)
    if re.search(r'laptop|sodimm|so-dimm|notebook',n,re.I): continue
    ty=re.search(r'DDR([345])',n,re.I); ram='DDR'+ty.group(1) if ty else ''
    g=re.search(r'(\d{1,3})\s*GB',n,re.I); gb=int(g.group(1)) if g else 0; sticks=1
    kit=re.search(r'\(?\s*(\d{1,2})\s*(?:GB)?\s*[x×]\s*(\d{1,2})\s*(?:GB)?\s*\)?',n,re.I)
    if kit:
        a,b=int(kit.group(1)),int(kit.group(2))
        cnt,size=(a,b) if a<=b else (b,a)   # "2 x 8GB", "(16X2)", "(16GBx2)", "(1x4GB)"
        if cnt in (1,2,4) and size in (4,8,16,24,32,48,64): sticks=cnt; gb=cnt*size if not g or int(g.group(1))!=cnt*size and int(g.group(1))==size else (int(g.group(1)) if g else cnt*size)
    elif re.search(r'\b(dual\s+kit|kit)\b',n,re.I) and not re.search(r'single\s+kit',n,re.I) and gb>=16: sticks=2
    sp=re.search(r'(\d{4})\s*(?:MHz|MT/?s|BUS|Mhz)?',n.replace(ram,'')); mts=int(sp.group(1)) if sp and 1300<int(sp.group(1))<10000 else 0
    rgb=1 if re.search('RGB',n) else 0
    stats['ram']+=1; stats['ram_bad']+=not(ram and gb)
    OUT['ram'].append([pid,n,price,st,ram,gb,sticks,mts,rgb])
# ---------------- storage
for r in L['storage']:
    pid,n,price,st=base(r)
    if re.search(r'enclosure|case|adapter|heatsink|cooler|external|portable',n,re.I): continue
    kind='hdd' if re.search(r'HDD|hard drive|\d{4,5}\s*RPM|surveillance|NAS',n,re.I) else 'nvme' if re.search(r'NVMe|PCIe|Gen\s?[345]',n,re.I) else 'sata' if re.search(r'SATA|2\.5',n,re.I) else ('nvme' if re.search(r'M\.2',n) else 'sata')
    c=re.search(r'(\d+(?:\.\d+)?)\s*(TB|GB)',n,re.I); gb=int(float(c.group(1))*(1000 if c.group(2).upper()=='TB' else 1)) if c else 0
    OUT['storage'].append([pid,n,price,st,kind,gb]); stats['storage']+=1
# ---------------- PSU
for r in L['psu']:
    pid,n,price,st=base(r)
    if re.search(r'cable|extension|tester|adapter',n,re.I): continue
    w=re.search(r'(\d{3,4})\s*-?\s*(?:W\b|Watt)',n,re.I); rating=int(w.group(1)) if w else 0
    if not rating:
        c=[int(x) for x in re.findall(r'(?<!\d)(\d{3,4})(?=[A-Za-z]{0,3}\b)',n) if 250<=int(x)<=1650 and int(x)%50==0]
        rating=c[0] if c else 0
    cert=next((c for c in ['Titanium','Platinum','Gold','Silver','Bronze','White'] if re.search(c,n,re.I)),'')
    if not cert and re.search(r'80\s*(\+|plus)',n,re.I): cert='Standard'
    mod='Fully modular' if re.search(r'full(y)?[- ]?modular',n,re.I) else 'Semi-modular' if re.search(r'semi[- ]?modular',n,re.I) else ''
    OUT['psu'].append([pid,n,price,st,rating,cert,mod]); stats['psu']+=1; stats['psu_now']+=not rating
# ---------------- fans
for r in L['fans']:
    pid,n,price,st=base(r)
    if not re.search(r'fan',n,re.I) or re.search(r'hub|controller only|splitter|cable|grill|filter|guard|screw',n,re.I) and not re.search(r'fan\b.*(3 in 1|pack)',n,re.I): continue
    m=re.search(r'(\d)\s*(?:in\s*1|-in-1|pack|pcs|x\s*\d{3})|\((\d)\s*pack\)|triple pack|\bduo\b',n,re.I)
    cnt=3 if re.search(r'triple pack',n,re.I) else 2 if re.search(r'\bduo\b',n,re.I) and not m else (int(m.group(1) or m.group(2)) if m and (m.group(1) or m.group(2)) else 1)
    cnt=max(1,min(cnt,5))
    sz=re.search(r'(120|140|80|92|200|240)\s*mm',n); rgb=1 if re.search('RGB',n) else 0
    OUT['fans'].append([pid,n,price,st,cnt,int(sz.group(1)) if sz else 120,rgb]); stats['fans']+=1
# ---------------- accessories
W=re.compile(r'wireless|bluetooth|2\.4g|multi-?\s?mode|multimode|tri-mode|dual-?\s?mode|triple mode',re.I)
for r in L['keyboard']:
    pid,n,price,st=base(r); sp=['Wireless' if W.search(n) else 'Wired']
    if re.search(r'mechanical',n,re.I): sp.append('mechanical')
    elif re.search(r'scissor',n,re.I): sp.append('scissor keys')
    if re.search(r'rgb|backlit',n,re.I): sp.append('backlit')
    if re.search(r'bangla',n,re.I): sp.append('Bangla layout')
    OUT['keyboard'].append([pid,n,price,st,' · '.join(sp),1 if re.search(r'(?<!s)\bRGB\b',n) else 0])
for r in L['mouse']:
    pid,n,price,st=base(r)
    if re.search(r'pad|mat\b',n,re.I): continue
    sp=['Wireless' if W.search(n) else 'Wired']
    if re.search(r'gaming',n,re.I): sp.append('gaming')
    if re.search(r'silent',n,re.I): sp.append('silent clicks')
    if re.search(r'vertical|ergonomic',n,re.I): sp.append('ergonomic')
    OUT['mouse'].append([pid,n,price,st,' · '.join(sp),1 if re.search(r'(?<!s)\bRGB\b',n) else 0])
for r in L['monitor']:
    pid,n,price,st=base(r)
    if re.search(r'\barm\b|stand|mount|bracket|cable|light bar|screen bar|riser',n,re.I) or not re.search('monitor|display',n,re.I): continue
    m=re.search(r'(\d{2}(?:\.\d{1,2})?)\s*(?:-?\s*inch|"|\s?Inch)',n,re.I); size=m.group(1) if m else ''
    if not size:
        m=re.search(r'\b(2[2-9]|3[2-9]|4[0-9])[A-Z]{1,3}\d',n); size=m.group(1) if m else ''
    if re.search(r'\b5K\b',n): res,rn='5K',2880
    elif re.search(r'\b(4K|UHD|2160)',n): res,rn='4K',2160
    elif re.search(r'\b(QHD|WQHD|2K|1440)',n,re.I): res,rn='QHD',1440
    elif re.search(r'\b(FHD|Full HD|1080)',n,re.I): res,rn='Full HD',1080
    elif re.search(r'\bHD\+?',n): res,rn='HD',900
    else: res,rn='',0
    hz=re.search(r'(\d{2,3})\s*hz',n,re.I); hz=int(hz.group(1)) if hz else 0
    pan=re.search(r'\b(QD[- ]OLED|OLED|IPS|VA)\b',n,re.I); pan=pan.group(1).upper() if pan else ''
    sp=[x for x in [(size+'"') if size else '',res,(f'{hz}Hz') if hz else '',pan,'curved' if re.search('curved',n,re.I) else '','touch' if re.search('touch',n,re.I) else ''] if x]
    OUT['monitor'].append([pid,n,price,st,' · '.join(sp),0,hz,rn])
for r in L['speaker']:
    pid,n,price,st=base(r)
    if re.search(r'banana|plug|cable|stand|mount',n,re.I): continue
    ch=re.search(r'\b([2-5])[.:]([01])(?:CH)?\b',n)
    t='Soundbar'+(' with subwoofer' if re.search('subwoofer',n,re.I) else '') if re.search('soundbar|sound bar',n,re.I) else f'{ch.group(1)}.{ch.group(2)} speakers' if ch else 'Stereo speakers' if re.search('bookshelf|stereo',n,re.I) else 'Portable speaker' if re.search('portable|party|outdoor|karaoke|mini',n,re.I) else 'Speakers'
    sp=[t]; w=re.search(r'\b(\d{1,3})W\b',n)
    if w and int(w.group(1))<500: sp.append(w.group(1)+'W')
    if re.search(r'bluetooth|\bBT\b|\dBT\b',n,re.I): sp.append('Bluetooth')
    if re.search(r'USB',n): sp.append('USB powered')
    OUT['speaker'].append([pid,n,price,st,' · '.join(sp),1 if re.search(r'(?<!s)\bRGB\b',n) else 0])
for r in L['webcam']:
    pid,n,price,st=base(r)
    if re.search(r'monitor|conference',n,re.I): continue
    hd=2160 if re.search(r'4K|2160|UHD',n,re.I) else 1440 if re.search(r'2K|1440',n,re.I) else 1080 if re.search(r'1080|FHD|Full HD',n,re.I) else 720 if re.search(r'720',n) else 0
    OUT['webcam'].append([pid,n,price,st,hd])
for k,v in OUT.items(): stats['N_'+k]=len(v); stats['S_'+k]=sum(1 for x in v if x[3]==0)
print(dict(stats))
json.dump(OUT,open('../data/builder_data.json','w'),ensure_ascii=False,separators=(',',':'))
