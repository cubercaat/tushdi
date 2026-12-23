# Lug'at: tools/ui.tsv -> public/ui/ru.js, en.js; tools/srv.tsv -> app/lang.php
import json,os
R=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
def rd(f):
    d={}
    for l in open(f'{R}/tools/{f}',encoding='utf8'):
        l=l.rstrip('\n')
        if not l: continue
        a=l.split('\t'); assert len(a)==3,l; a[1]=a[1].replace('{} сум','{}\u00a0сум'); a[2]=a[2].replace('{} UZS','{}\u00a0UZS'); n=a[0].count('{}'); assert a[1].count('{}')==n and a[2].count('{}')==n,('{}',l)
        assert d.get(a[0],a[1:])==a[1:],('takror',l); d[a[0]]=a[1:]
    return d
u=rd('ui.tsv'); s=rd('srv.tsv')
for i,l in enumerate(('ru','en')): open(f'{R}/public/ui/{l}.js','w',encoding='utf8').write(f'WORDS.{l}='+json.dumps({k:v[i] for k,v in u.items()},ensure_ascii=False,separators=(',',':'))+';\n')
q=lambda x:"'"+x.replace('\\','\\\\').replace("'","\\'")+"'"
open(f'{R}/app/lang.php','w',encoding='utf8').write("<?php\n// tools/lang.py yaratadi. Kalit => [ruscha, inglizcha]\nreturn [\n"+''.join(f"    {q(k)} => [{q(v[0])}, {q(v[1])}],\n" for k,v in s.items())+"];\n")
print(len(u),len(s))
