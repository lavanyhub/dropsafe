"""Scene pipeline: full-screen photos, a wide cut and a tall cut for phones. Usage: python3 scripts/scenes.py <folder with name.png and name-tall.png>"""
import sys,os
from PIL import Image
src,out=sys.argv[1],os.path.join(os.path.dirname(os.path.abspath(__file__)), '../public/img/scene'); os.makedirs(out,exist_ok=True)
for n in 'platform hill street berth'.split():
    for suf,ws in (('',(1200,1920)),('-tall',(640,960))):
        f=f'{src}/{n}{suf}.png'
        if not os.path.exists(f): f=f'{src}/{n}.png'
        im=Image.open(f).convert('RGB')
        if suf and im.width>im.height: w=im.height*3//4; im=im.crop(((im.width-w)//2,0,(im.width+w)//2,im.height))
        for w in ws:
            s=im.resize((w,round(im.height*w/im.width)),Image.LANCZOS)
            for e,o in (('avif',dict(quality=58,speed=4)),('webp',dict(quality=78,method=6))):
                t=f'{out}/{n}{suf}-{w}.{e}'; s.save(t,**o); print(os.path.basename(t),os.path.getsize(t)//1024,end='  ')
