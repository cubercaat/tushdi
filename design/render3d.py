import bpy,math,sys,random
from mathutils import Vector
R=math.radians
S=bpy.context.scene
def reset():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    global S,ROOT; S=bpy.context.scene
    ROOT=bpy.data.objects.new('root',None); S.collection.objects.link(ROOT)
def hx(h):
    c=[int(h[i:i+2],16)/255 for i in(1,3,5)]; return tuple(x/12.92 if x<=.04045 else((x+.055)/1.055)**2.4 for x in c)+(1,)
M={}
def mat(n):
    if n in bpy.data.materials: return bpy.data.materials[n]
    col,met,rough,coat,trans,emit={'dark':('#11573f',.3,.3,1,0,0),'deep':('#087a50',.15,.28,1,0,0),'em':('#00de86',.35,.24,1,0,0),'gold':('#1df0a0',.72,.22,.6,0,0),'neon':('#38f5a5',0,.3,.4,0,1.1),
      'cyan':('#00c8f0',.2,.22,1,0,.25),'white':('#dff5ea',.0,.3,.8,0,0),'silver':('#cfe3da',1,.18,.3,0,0),'glass':('#7dffc9',0,.06,0,.92,0),'black':('#0a241b',.2,.3,1,0,0)}[n]
    m=bpy.data.materials.new(n); m.use_nodes=True; p=next(x for x in m.node_tree.nodes if x.type=='BSDF_PRINCIPLED'); i=p.inputs
    i['Base Color'].default_value=hx(col); i['Metallic'].default_value=met; i['Roughness'].default_value=rough; i['Coat Weight'].default_value=coat; i['Coat Roughness'].default_value=.08; i['Transmission Weight'].default_value=trans; i['IOR'].default_value=1.45
    if emit: i['Emission Color'].default_value=hx(col); i['Emission Strength'].default_value=emit
    return m
def add(o,m,loc=(0,0,0),rot=(0,0,0),par=None,smooth=True):
    if o.name not in S.collection.objects: 
        try: S.collection.objects.link(o)
        except RuntimeError: pass
    o.data.materials.clear(); o.data.materials.append(mat(m)); o.location=loc; o.rotation_euler=[R(a) for a in rot]; o.parent=par or ROOT
    if smooth and o.type=='MESH':
        for f in o.data.polygons: f.use_smooth=True
    return o
def prim(f,**k): f(**k); o=bpy.context.active_object; 
def bev(o,w,seg=6):
    b=o.modifiers.new('b','BEVEL'); b.width=w; b.segments=seg; b.limit_method='ANGLE'; b.angle_limit=R(35); 
    n=o.modifiers.new('n','WEIGHTED_NORMAL'); n.keep_sharp=False; return o
def box(x,y,z,m,loc=(0,0,0),rot=(0,0,0),r=.08,par=None):
    bpy.ops.mesh.primitive_cube_add(size=1); o=bpy.context.active_object; o.scale=(x,y,z); bpy.ops.object.transform_apply(location=False,rotation=False,scale=True); return add(bev(o,min(r,min(x,y,z)*.49)),m,loc,rot,par)
def cyl(r,d,m,loc=(0,0,0),rot=(90,0,0),b=.04,par=None,r2=None):
    if r2 is None: bpy.ops.mesh.primitive_cylinder_add(radius=r,depth=d,vertices=96)
    else: bpy.ops.mesh.primitive_cone_add(radius1=r,radius2=r2,depth=d,vertices=96)
    return add(bev(bpy.context.active_object,b),m,loc,rot,par)
def sph(r,m,loc,sc=(1,1,1),par=None):
    bpy.ops.mesh.primitive_uv_sphere_add(radius=r,segments=64,ring_count=32); o=add(bpy.context.active_object,m,loc,par=par); o.scale=sc; return o
def tor(R1,r,m,loc=(0,0,0),rot=(90,0,0),sc=(1,1,1),par=None):
    bpy.ops.mesh.primitive_torus_add(major_radius=R1,minor_radius=r,major_segments=96,minor_segments=24); o=add(bpy.context.active_object,m,loc,rot,par); o.scale=sc; return o
def rnd(pts,rad,n=8):
    "yumaloq burchakli poligon"
    out=[]; L=len(pts); rs=rad if isinstance(rad,list) else [rad]*L
    for i in range(L):
        p=Vector(pts[i]); a=Vector(pts[i-1])-p; b=Vector(pts[(i+1)%L])-p; r=min(rs[i],a.length*.48,b.length*.48)
        if r<=0: out.append(p); continue
        s=p+a.normalized()*r; e=p+b.normalized()*r
        for k in range(n+1): t=k/n; out.append(s*(1-t)**2+p*2*t*(1-t)+e*t*t)
    return out
def ext(polys,d,m,loc=(0,0,0),rot=(90,0,0),b=.04,par=None):
    "2D shakl (x,z), qalinlik d; oldinga -Y qaraydi"
    c=bpy.data.curves.new('c','CURVE'); c.dimensions='2D'; c.fill_mode='BOTH'; c.extrude=max(d/2-b,.001); c.bevel_depth=b; c.bevel_resolution=5; c.offset=-b
    for pts in polys:
        s=c.splines.new('POLY'); s.points.add(len(pts)-1); s.use_cyclic_u=True
        for q,p in zip(s.points,pts): q.co=(p[0],p[1],0,1)
    o=bpy.data.objects.new('e',c); return add(o,m,loc,rot,par)
def tube(pts,r,m,loc=(0,0,0),rot=(90,0,0),cyc=False,par=None):
    c=bpy.data.curves.new('t','CURVE'); c.dimensions='3D'; c.bevel_depth=r; c.bevel_resolution=8; c.use_fill_caps=True
    s=c.splines.new('POLY'); s.points.add(len(pts)-1); s.use_cyclic_u=cyc
    for q,p in zip(s.points,pts): q.co=(p[0],p[1],p[2] if len(p)>2 else 0,1)
    o=bpy.data.objects.new('t',c); add(o,m,loc,rot,par)
    if not cyc:
        for p in(pts[0],pts[-1]): e=sph(r,m,(0,0,0)); e.parent=o; e.location=(p[0],p[1],p[2] if len(p)>2 else 0)
    return o
def grp(loc=(0,0,0),rot=(0,0,0),sc=1,par=None):
    o=bpy.data.objects.new('g',None); S.collection.objects.link(o); o.parent=par or ROOT; o.location=loc; o.rotation_euler=[R(a) for a in rot]; o.scale=(sc,)*3; return o
RR=lambda w,h,r:rnd([(-w/2,-h/2),(w/2,-h/2),(w/2,h/2),(-w/2,h/2)],r)
ARROW=rnd([(-.13,.52),(.13,.52),(.13,.02),(.36,.02),(0,-.36),(-.36,.02),(-.13,.02)],[.05,.05,.02,.07,.05,.07,.02])
def mark(m,loc,sc=1,par=None,d=.1):
    g=grp(loc,(0,0,0),sc,par); ext([ARROW],d,m,(0,0,.06),b=.03,par=g); ext([RR(.74,.15,.07)],d,m,(0,0,-.5),b=.03,par=g); return g
def coin(loc,rot=(0,0,0),sc=1,par=None):
    g=grp(loc,rot,sc,par); cyl(1,.26,'gold',b=.06,par=g); tor(.86,.055,'gold',(0,-.13,0),par=g); cyl(.79,.02,'deep',(0,-.135,0),b=.005,par=g); mark('gold',(0,-.17,.03),.84,g,.1); return g
def card(loc,rot,m,sc=1,par=None,chip='silver'):
    g=grp(loc,rot,sc,par); ext([RR(2.5,1.58,.2)],.09,m,b=.03,par=g); ext([RR(.42,.32,.07)],.05,chip,(-.8,-.045,.2),b=.015,par=g)
    for i in range(3): ext([RR(.34,.07,.03)],.03,'white',(-.8+i*.48,-.045,-.25),b=.01,par=g)
    ext([RR(.6,.07,.03)],.03,'white',(-.67,-.045,-.5),b=.01,par=g); tor(.17,.03,'neon' if m!='em' else 'white',(.78,-.05,-.42),par=g); tor(.17,.03,'cyan',(.98,-.05,-.42),par=g); return g
# ------------------------------ buyumlar
def wallet():
    card((-.1,.16,.95),(0,-8,0),'em',.98); card((.15,.34,.72),(0,7,0),'cyan',.94)
    box(3.1,.95,2.15,'dark',(0,0,-.15),r=.3); box(3.12,.2,.1,'neon',(0,-.42,.62),r=.04)
    box(1.35,.36,.78,'deep',(1.1,-.5,-.1),r=.2); cyl(.2,.16,'gold',(.8,-.72,-.1),b=.04); mark('em',(-.75,-.5,-.35),.62,d=.08)
    coin((-1.75,-.75,-1.0),(0,0,-22),.52); coin((1.85,-.8,-1.1),(12,0,26),.42)
def coin1(): coin((0,0,0),(0,0,0),1.35)
def cards(): card((.2,.4,.45),(0,-14,0),'dark',1.1); card((-.1,-.15,-.3),(0,-4,0),'em',1.1)
def plane():
    g=grp((0,0,0),(0,0,0),1.25); A=(1.3,1.05); B=(-1.35,.1); C=(-.35,-.28); D=(.62,-1.0); 
    ext([rnd([A,B,C],[.1,.1,.05])],.16,'em',b=.05,par=g); ext([rnd([A,(-.12,-.4),D],[.1,.05,.12])],.16,'gold',(0,.02,0),b=.05,par=g); ext([rnd([(-.38,-.24),(-.3,-1.02),(.06,-.55),(.3,-.05)],[.03,.08,.04,.03])],.14,'cyan',(0,.16,0),b=.04,par=g)
def mega():
    g=grp((-.1,0,.05),(0,-16,0),1.12); cyl(.42,1.35,'em',(.25,0,0),(0,90,0),.05,g,1.0); tor(1.0,.09,'gold',(.95,0,0),(0,90,0),par=g); cyl(.9,.03,'black',(.93,0,0),(0,90,0),.005,g); sph(.3,'neon',(.95,0,0),(.6,1,1),g)
    cyl(.46,.6,'dark',(-.68,0,0),(0,90,0),.12,g); box(.34,.3,.85,'deep',(-.55,0,-.72),(0,14,0),.13,g)
    for r,s in((.42,'cyan'),(.72,'cyan')): tube([(1.35+math.cos(a)*r,math.sin(a)*r) for a in[R(x) for x in range(-38,39,4)]],.05,s,par=g)
def group():
    def p(x,y,z,s,m,h): g=grp((x,y,z),(0,0,0),s); sph(.44,h,(0,0,.78),par=g); ext([rnd([(-.8,-.85),(.8,-.85),(.8,.18),(-.8,.18)],[.16,.16,.72,.72])],.72,m,b=.2,par=g)
    p(-1.02,.45,.12,.86,'dark','deep'); p(1.02,.45,.12,.86,'dark','deep'); p(0,-.25,-.12,1.12,'em','gold')
def link():
    def L(loc,m): 
        pts=[(math.cos(a)*.52+(.52 if math.cos(a)>0 else -.52),math.sin(a)*.52) for a in[R(x+.01) for x in range(0,360,6)]]; g=grp(loc,(0,-38,0)); return tube(pts,.2,m,par=g,cyc=True),g
    _,a=L((-.58,0,-.45),'em'); _,b=L((.58,0,.45),'dark'); a.rotation_euler=(R(0),R(-38),R(0)); b.rotation_euler=(R(24),R(-38),R(0)); a.rotation_euler[0]=R(-18); a.scale=b.scale=(1.18,)*3; tor(.0001,.0001,'em')
def gear():
    n=8; pts=[]
    for i in range(n):
        for a,r in((-14,1.0),(-9,1.34),(9,1.34),(14,1.0)): t=R(i*360/n+a); pts.append((math.cos(t)*r,math.sin(t)*r))
    ext([rnd(pts,.09),[(math.cos(R(a))*.52,-math.sin(R(a))*.52) for a in range(0,360,5)]],.52,'dark',b=.08); tor(.62,.08,'em',(0,-.27,0)); cyl(.4,.3,'gold',b=.08)
def gift():
    box(2.1,2.1,1.55,'deep',(0,0,-.5),r=.12); box(2.35,2.35,.5,'em',(0,0,.5),r=.13)
    for v in((.44,2.14,1.58),(2.14,.44,1.58)): box(*v,'white',(0,0,-.5),r=.05)
    for v in((.46,2.4,.54),(2.4,.46,.54)): box(*v,'white',(0,0,.5),r=.06)
    for s in(-1,1): o=tor(.42,.13,'white',(s*.45,0,1.05),(90,s*-28,0),(1.15,.75,1.5))
    sph(.2,'gold',(0,0,.92)); coin((1.65,-1.35,-.95),(8,0,24),.42); coin((-1.7,-1.0,.95),(-14,0,-28),.34)
def crown():
    n=5; pts=[(-1.25,-.6),(1.25,-.6),(1.5,.72),(.72,.12),(0,1.15),(-.72,.12),(-1.5,.72)]
    ext([rnd(pts,[.12,.12,.1,.1,.1,.1,.1])],.62,'gold',b=.1); box(2.72,.86,.4,'deep',(0,0,-.72),r=.14)
    for x,z,r in((-1.52,.9,.2),(0,1.32,.24),(1.52,.9,.2)): sph(r,'neon',(x,0,z))
    for x,m in((-.75,'cyan'),(0,'white'),(.75,'cyan')): sph(.13,m,(x,-.42,-.72),(1,.6,1))
def shield():
    f=lambda s:rnd([(0,1.45*s),(1.18*s,1.0*s),(1.1*s,-.35*s),(0,-1.45*s),(-1.1*s,-.35*s),(-1.18*s,1.0*s)],[.2,.25,.7,.25,.7,.25])
    ext([f(1.08)],.5,'dark',b=.12); ext([f(.84)],.2,'em',(0,-.26,0),b=.06); tube([(-.42,-.02),(-.1,-.36),(.5,.36)],.12,'white',(0,-.44,.02))
def qr():
    box(2.7,.34,2.7,'dark',r=.16); box(2.36,.1,2.36,'black',(0,-.15,0),r=.05); u=.27; random.seed(5); g=grp((0,-.24,0))
    fin=[(0,0),(5,0),(0,5)]
    for a,b in fin: x=(a+1-3.5)*u; z=(3.5-b-1)*u; ext([RR(u*2.9,u*2.9,.12),RR(u*1.75,u*1.75,.07)[::-1]],.12,'em',(x,0,z),b=.025,par=g); box(u*.95,.12,u*.95,'cyan',(x,0,z),r=.05,par=g)
    for i in range(8):
        for j in range(8):
            if (i<3 and j<3) or(i>4 and j<3) or(i<3 and j>4) or random.random()<.42: continue
            box(u*.86,.12,u*.86,'em' if (i+j)%5 else 'white',((i-3.5)*u,0,(3.5-j)*u),r=.045,par=g)
def code():
    box(3.0,.4,2.2,'dark',r=.2); box(2.7,.06,1.55,'black',(0,-.2,-.16),r=.03)
    for i,m in enumerate(('em','cyan','white')): sph(.08,m,(-1.2+i*.24,-.21,.85),(1,.5,1))
    tube([(-.42,.42),(-.86,0),(-.42,-.42)],.095,'em',(0,-.32,-.16)); tube([(.42,.42),(.86,0),(.42,-.42)],.095,'em',(0,-.32,-.16)); tube([(.16,.5),(-.16,-.5)],.085,'cyan',(0,-.32,-.16))
def receipt():
    w=1.05; z=[(-w,-1.25)]+[(-w+(i+1)*2*w/6,-1.5 if i%2==0 else -1.25) for i in range(5)]+[(w,-1.25),(w,1.45),(-w,1.45)]
    ext([rnd(z,[.05]*7+[.2,.2])],.24,'white',(-.15,0,0),b=.05)
    for i,(l,m) in enumerate(((.9,'deep'),(1.4,'silver'),(1.4,'silver'),(.8,'silver'))): ext([RR(l,.14,.06)],.06,m,(-.15-(1.4-l)/2,-.13,.95-i*.42),b=.02)
    cyl(.66,.3,'em',(.85,-.35,-.85),b=.1); tube([(-.26,0),(-.06,-.2),(.3,.2)],.085,'white',(.85,-.55,-.85))
def chat():
    def bub(w,h,m,loc,s): ext([rnd([(-w,-h),(s*w*.55-.18,-h),(s*w*.75,-h-.42),(s*w*.55+.22,-h),(w,-h),(w,h),(-w,h)] if s<0 else [(-w,-h),(w,-h),(w,h),(-w,h)],[.32,.05,.05,.05,.32,.32,.32] if s<0 else .32)],.42,m,loc,b=.12)
    bub(1.1,.74,'dark',(.45,.4,.55),1); bub(1.15,.76,'em',(-.35,-.2,-.25),-1)
    for i in(-1,0,1): sph(.14,'white',(-.35+i*.46,-.44,-.25),(1,.6,1))
OBJ={k:v for k,v in globals().items() if k in('wallet','coin1','cards','plane','mega','group','link','gear','gift','crown','shield','qr','code','receipt','chat')}
def lights():
    def A(loc,size,e,col,sy=None):
        l=bpy.data.lights.new('a','AREA'); l.shape='RECTANGLE'; l.size=size; l.size_y=sy or size; l.energy=e; l.color=hx(col)[:3]; o=bpy.data.objects.new('a',l); S.collection.objects.link(o); o.location=loc; o.rotation_euler=(-Vector(loc)).to_track_quat('-Z','Y').to_euler()
    A((-4,-5,6),4,620,'#ffffff'); A((5,-4,1.5),1.2,210,'#e9fff5',5); A((3.5,4.5,3.5),3.5,900,'#38f5a5'); A((-5.5,2.5,-1),3,420,'#00d9ff'); A((0,-6,-3),5,70,'#9affd6')
    w=bpy.data.worlds.new('w'); S.world=w; w.use_nodes=True; bg=next(n for n in w.node_tree.nodes if n.type=='BACKGROUND'); bg.inputs[0].default_value=hx('#1d4a3a'); bg.inputs[1].default_value=.55
def render(name,px,smp):
    reset(); OBJ[name](); ROOT.rotation_euler=(R(-4),0,R(-26 if name not in('plane',) else -14)); 
    if name=='gift': ROOT.rotation_euler=(0,0,R(-33))
    lights(); bpy.context.view_layer.update()
    c=bpy.data.cameras.new('c'); c.type='PERSP'; c.lens=85; co=bpy.data.objects.new('c',c); S.collection.objects.link(co); S.camera=co
    d=Vector((0,-1,.34 if name!='gift' else .5)).normalized(); q=(-d).to_track_quat('-Z','Y'); co.rotation_euler=q.to_euler(); dg=bpy.context.evaluated_depsgraph_get(); P=[]
    for o in S.objects:
        if o.type in('MESH','CURVE') and not o.hide_render:
            e=o.evaluated_get(dg); me=e.to_mesh(); st=max(1,len(me.vertices)//400); P+=[o.matrix_world@v.co for v in list(me.vertices)[::st]]; e.to_mesh_clear()
    inv=q.inverted().to_matrix(); L=[inv@p for p in P]; D=11.5; tan=18/85
    # markazlash va sig'dirish
    cx=(min(p.x for p in L)+max(p.x for p in L))/2; cy=(min(p.y for p in L)+max(p.y for p in L))/2
    for _ in range(12):
        xs=[(p.x-cx)/(D-p.z) for p in L]; ys=[(p.y-cy)/(D-p.z) for p in L]; cx+=(min(xs)+max(xs))/2*D; cy+=(min(ys)+max(ys))/2*D; D*=max(max(xs)-min(xs),max(ys)-min(ys))/2/(tan*.95)
    co.location=q.to_matrix()@Vector((cx,cy,D))
    S.render.engine='CYCLES'; S.cycles.device='CPU'; S.cycles.samples=smp; S.cycles.use_denoising=True; S.cycles.denoiser='OPENIMAGEDENOISE'; S.cycles.max_bounces=6; S.cycles.use_adaptive_sampling=True
    S.render.film_transparent=True; S.render.resolution_x=S.render.resolution_y=px; S.render.resolution_percentage=100; S.view_settings.view_transform='Khronos PBR Neutral'; S.view_settings.exposure=.22
    S.render.image_settings.file_format='PNG'; S.render.image_settings.color_mode='RGBA'; S.render.filepath=f'./out/{name}.png'; bpy.ops.render.render(write_still=True)
if __name__=='__main__':
    px,smp=int(sys.argv[1]),int(sys.argv[2])
    for n in (sys.argv[3:] or OBJ): render(n,px,smp)
