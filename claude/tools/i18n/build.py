import json,sys,importlib,re
dest=sys.argv[1]
S=json.load(open('strings.json'))
def q(s): return '"'+s.replace('\\','\\\\').replace('"','\\"').replace('\n','\\n')+'"'
def header(lang):
    h='"Project-Id-Version: AssetMatch 0.10.2\\n"\n'
    if lang: h+='"Language: %s\\n"\n'%lang
    h+='"MIME-Version: 1.0\\n"\n"Content-Type: text/plain; charset=UTF-8\\n"\n"Content-Transfer-Encoding: 8bit\\n"\n"Plural-Forms: nplurals=2; plural=%s;\\n"\n'%('(n > 1)' if lang=='fr_FR' else '(n != 1)')
    return '#\nmsgid ""\nmsgstr ""\n'+h+'\n'
fmt=re.compile(r'%(\d+\$)?[sd]')
for lang,mod in [(None,None),('en_GB',None),('en_US',None),('fr_FR','fr'),('es_ES','es'),('de_DE','de')]:
    D=json.load(open(mod+'.json')) if mod else None
    T=[D[x[1]] for x in S] if D else None
    out=header(lang)
    for i,(ctx,s,p,files) in enumerate(S):
        out+='#: '+' '.join(files)+'\n'
        if fmt.search(s) or (p and fmt.search(p)): out+='#, php-format\n'
        if ctx: out+='msgctxt '+q(ctx)+'\n'
        out+='msgid '+q(s)+'\n'
        if p:
            out+='msgid_plural '+q(p)+'\n'
            tr=T[i] if T else (['',''] if lang is None else [s,p])
            assert isinstance(tr,list),(mod,i)
            out+='msgstr[0] '+q(tr[0])+'\nmsgstr[1] '+q(tr[1])+'\n\n'
        else:
            tr=T[i] if T else ('' if lang is None else s)
            assert isinstance(tr,str),(mod,i)
            if T: assert sorted(fmt.findall(tr))==sorted(fmt.findall(s)),(mod,i,s,tr)
            out+='msgstr '+q(tr)+'\n\n'
    name='assetmatch.pot' if lang is None else lang+'.po'
    open(dest+'/'+name,'w').write(out)
print('ok')
