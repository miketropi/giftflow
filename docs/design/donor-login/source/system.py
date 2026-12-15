# Design system helpers for the donor sign-in mockups. Every block is placed by a cursor, so nothing overlaps.
import json, random, textwrap
els=[]; _n=[0]
def nid():
    _n[0]+=1; return f"d{_n[0]:04d}"
# Tokens (mirror assets/css/donation-form-v2.css; hex approximations of the live theme)
INK='#1e1e1e'; BODY='#343a40'; MUTED='#6c757d'; LINE='#adb5bd'; PAPER='#fbf8f2'
SURFACE='#eeebe4'; WHITE='#ffffff'; ACCENT='#ff7a00'; ACCENT_TINT='#fff1e0'
DANGER='#b3261e'; DANGER_TINT='#fdecea'; SUCCESS='#2b8a3e'; SUCCESS_TINT='#e6f4ea'
DISABLED='#dcdcdc'; FROST='#e4e1d9'; GREY_NOTE='#868e96'
ROUND_CARD={'type':3}; ROUND_CTRL={'type':3}
SP=8  # spacing grid unit
def base(t,x,y,w,h,stroke=INK,bg='transparent',fill='solid',sw=1,ss='solid',round_=None):
    return dict(id=nid(),type=t,x=x,y=y,width=w,height=h,angle=0,strokeColor=stroke,backgroundColor=bg,fillStyle=fill,strokeWidth=sw,strokeStyle=ss,roughness=0,opacity=100,groupIds=[],frameId=None,roundness=round_,seed=random.randint(1,10**6),version=1,versionNonce=random.randint(1,10**6),isDeleted=False,boundElements=None,updated=1,link=None,locked=False)
def rect(x,y,w,h,bg=WHITE,stroke=LINE,radius=None,ss='solid',sw=1,fill='solid'):
    els.append(base('rectangle',x,y,w,h,stroke=stroke,bg=bg,fill=fill,sw=sw,ss=ss,round_=radius))
def line_text_width(s,size): return max(len(l) for l in s.split('\n'))*size*0.55
def text(x,y,s,size=14,color=BODY,w=None,align='left'):
    lines=s.split('\n'); h=size*1.25*len(lines)
    tw=w or line_text_width(s,size)
    d=base('text',x,y,tw,h,stroke=color)
    d.update(text=s,fontSize=size,fontFamily=2,textAlign=align,verticalAlign='top',containerId=None,originalText=s,lineHeight=1.25,autoResize=True)
    els.append(d); return h
def para(x,y,s,size,maxw,color=BODY,align='left'):
    cols=max(8,int(maxw/(size*0.55)))
    lines=[]
    for part in s.split('\n'):
        lines+= textwrap.wrap(part,cols) or ['']
    body='\n'.join(lines)
    text(x,y,body,size,color,w=maxw,align=align)
    return size*1.25*len(lines)
def arrow(x,y,dx,dy,color=INK):
    d=base('arrow',x,y,abs(dx),abs(dy),stroke=color)
    d.update(points=[[0,0],[dx,dy]],lastCommittedPoint=None,startBinding=None,endBinding=None,startArrowhead=None,endArrowhead='arrow')
    els.append(d)
def label_title(x,y,s):
    text(x,y,s,20,INK)
    return 20*1.25
def frame_title(x,y,s,sub=None):
    text(x,y,s,20,INK)
    if sub: text(x,y+28,sub,13,GREY_NOTE)

# ---- components (return next y) ----
def title_row(x,y,w,title,close=True):
    text(x,y+4,title,22,INK)
    if close:
        rect(x+w-32,y,32,32,bg=SURFACE,stroke=SURFACE,radius=ROUND_CTRL)
        text(x+w-32+11,y+5,"×",18,BODY)
    return y+32
def subtitle(x,y,w,s):
    return y+para(x,y,s,14,w,MUTED)+SP*2
def tabs(x,y,w,items,active):
    rect(x,y,w,40,bg=SURFACE,stroke=LINE,radius=ROUND_CTRL)
    n=len(items); seg=(w-8)/n
    for i,label in enumerate(items):
        sx=x+4+i*seg
        if label==active:
            rect(sx,y+4,seg,32,bg=WHITE,stroke=WHITE,radius=ROUND_CTRL)
        tw=line_text_width(label,14)
        text(sx+(seg-tw)/2,y+12,label,14,INK if label==active else BODY,w=tw)
    return y+40+SP*2
def field(x,y,w,label,placeholder='',value=None,helper=None,error=None,ok=False):
    text(x,y,label,14,BODY); y+=14*1.25+6
    bordered = DANGER if error else LINE
    rect(x,y,w,44,bg=WHITE,stroke=bordered,radius=ROUND_CTRL,sw=2 if error else 1)
    show = value if value else placeholder
    colr = INK if value else GREY_NOTE
    text(x+14,y+14,show,16,colr)
    y+=44
    msg=error or helper
    if msg:
        y+=6+para(x,y+6,msg,12,w,DANGER if error else MUTED)
        return y+SP
    return y+SP*2
def check_row(x,y,w,label,link=None):
    rect(x,y+1,16,16,bg=WHITE,stroke=LINE,radius={'type':3})
    text(x+24,y+1,label,14,BODY)
    if link:
        lw=line_text_width(link,14)
        text(x+w-lw,y+1,link,14,ACCENT,w=lw)
    return y+24+SP*2
def button(x,y,w,label,kind='primary'):
    if kind=='primary': bg,stroke,col=ACCENT,ACCENT,WHITE
    elif kind=='disabled': bg,stroke,col=DISABLED,DISABLED,WHITE
    else: bg,stroke,col=WHITE,LINE,INK
    rect(x,y,w,48,bg=bg,stroke=stroke,radius=ROUND_CTRL)
    tw=line_text_width(label,16)
    text(x+(w-tw)/2,y+15,label,16,col,w=tw)
    return y+48+SP*2
def divider(x,y,w,label='or'):
    half=(w-line_text_width(label,13)-16)/2
    rect(x,y+8,half,1,bg=LINE,stroke=LINE)
    tw=line_text_width(label,13)
    text(x+half+8,y+1,label,13,GREY_NOTE,w=tw)
    rect(x+half+16+tw,y+8,half,1,bg=LINE,stroke=LINE)
    return y+16+SP*2
def google_button(x,y,w):
    rect(x,y,w,44,bg=WHITE,stroke=LINE,radius=ROUND_CTRL,ss='dashed')
    label='G   Continue with Google'
    tw=line_text_width(label,15)
    text(x+(w-tw)/2,y+14,label,15,BODY,w=tw)
    tag='SPEC'
    text(x+w-44,y-14,tag,11,GREY_NOTE)
    return y+44+SP*2
def footer_line(x,y,w,plain,link):
    s=plain+link
    tw=line_text_width(s,14)
    sx=x+(w-tw)/2
    text(sx,y,plain,14,MUTED,w=line_text_width(plain,14))
    text(sx+line_text_width(plain,14),y,link,14,ACCENT,w=line_text_width(link,14))
    return y+14*1.25+SP*2
def banner(x,y,w,msg,kind='error'):
    bg,stroke,col=(DANGER_TINT,DANGER,DANGER) if kind=='error' else (SUCCESS_TINT,SUCCESS,SUCCESS)
    inner=w-24
    cols=max(8,int(inner/(14*0.55)))
    lines=textwrap.wrap(msg,cols) or ['']
    h=14*1.25*len(lines)+24
    rect(x,y,w,h,bg=bg,stroke=stroke,radius=ROUND_CTRL)
    text(x+12,y+12,'\n'.join(lines),14,col,w=inner)
    return y+h+SP*2
def card_shell(x,y,w,h):
    rect(x,y,w,h,bg=PAPER,stroke=INK,radius=ROUND_CARD)
def frame(x,y,w,h,label):
    rect(x,y,w,h,bg=FROST,stroke=GREY_NOTE,radius={'type':3},ss='dashed')
    text(x+12,y+12,label,12,GREY_NOTE)
