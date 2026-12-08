import re,os,sys,json
root=sys.argv[1];dom=sys.argv[2]
S=r"""('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")"""
W=r'\s*'
pats=[('s',re.compile(r"\b(?:__|__s)\("+W+S+W+","+W+r"['\"]"+dom+r"['\"]"+W+r"\)")),
      ('n',re.compile(r"\b_n\("+W+S+W+","+W+S+W+r",[^,]+,"+W+r"['\"]"+dom+r"['\"]"+W+r"\)")),
      ('x',re.compile(r"\b_[sx]?x\("+W+S+W+","+W+S+W+","+W+r"['\"]"+dom+r"['\"]"+W+r"\)"))]
def un(q):
    b=q[1:-1]
    if q[0]=="'": return b.replace("\\'","'").replace("\\\\","\\")
    return b.encode().decode('unicode_escape')
out={}
for d,_,fs in os.walk(root):
    r=os.path.relpath(d,root).split(os.sep)[0]
    if r in ('.git','.github','claude','vendor','locales','docs','tools'): continue
    for f in fs:
        if not f.endswith(('.php','.twig')): continue
        t=open(os.path.join(d,f),encoding='utf-8').read()
        rel=os.path.relpath(os.path.join(d,f),root)
        for k,p in pats:
            for m in p.finditer(t):
                if k=='s': key=('',un(m.group(1)),None)
                elif k=='n': key=('',un(m.group(1)),un(m.group(2)))
                else: key=(un(m.group(1)),un(m.group(2)),None)
                out.setdefault(key,[]).append(rel)
json.dump([[a,b,c,sorted(set(v))] for (a,b,c),v in sorted(out.items(),key=lambda x:x[0][1].lower())],open('strings.json','w'),ensure_ascii=False,indent=0)
print(len(out))
