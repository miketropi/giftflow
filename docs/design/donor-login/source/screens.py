import json
exec(open('system.py', encoding='utf-8').read())

# Real tokens: fallbacks in assets/css/donation-form-v2.css (live theme presets may override)
INK='#0a0a0a'; BODY='#0a0a0a'; PAPER='#ffffff'; SURFACE='#f4f4f4'; MUTED='#525252'
ACCENT='#7f4d3e'; SUCCESS='#039590'; DANGER='#b3261e'
LINE='#989898'; LINE_SOFT='#d8d8d8'; DISABLED='#d9d3cf'; WHITE='#ffffff'
SUCCESS_TINT='#e7f5f4'; DANGER_TINT='#fbeceb'; GREY_NOTE='#868e96'
ROUND_CARD={'type':3}; ROUND_CTRL={'type':3}
PAD=24; TABS=['Log in','Register','Forgot password']

def card(x,y,w,title,body,**kw):
    idx=len(els)
    yy=title_row(x+PAD,y+PAD,w-2*PAD,title)
    end=body(x+PAD,yy,w-2*PAD,**kw)
    h=end-y+PAD
    els.insert(idx,base('rectangle',x,y,w,h,stroke=INK,bg=PAPER,round_=ROUND_CARD))
    return y+h

def b_login(x,y,w,error=None):
    y=subtitle(x,y,w,"Log in to fill in your details and keep your donations in one place.")
    y=tabs(x,y,w,TABS,'Log in')
    if error: y=banner(x,y,w,error,'error')
    y=field(x,y,w,"Email or username","name@example.com")
    y=field(x,y,w,"Password","••••••••")
    y=check_row(x,y,w,"Keep me logged in",link="Forgot password?")
    y=button(x,y,w,"Log in")
    y=divider(x,y,w)
    y=google(x,y,w)
    return footer_line(x,y,w,"New here? ","Create an account")

def b_register(x,y,w,mobile=False,inline=None):
    y=subtitle(x,y,w,"Create a donor account to track your donations.")
    y=tabs(x,y,w,TABS,'Register')
    y=field(x,y,w,"Email address","name@example.com",error=inline)
    if mobile:
        y=field(x,y,w,"First name","e.g. Ann")
        y=field(x,y,w,"Last name","e.g. Lee")
    else:
        half=(w-12)/2
        y1=field(x,y,half,"First name","e.g. Ann")
        y2=field(x+half+12,y,half,"Last name","e.g. Lee")
        y=max(y1,y2)
    y=field(x,y,w,"Password","••••••••",helper="At least 8 characters.")
    y=button(x,y,w,"Create account")
    y=divider(x,y,w)
    y=google(x,y,w)
    return footer_line(x,y,w,"Already have an account? ","Log in")

def b_forgot(x,y,w,success=None):
    y=subtitle(x,y,w,"Enter your email or username. If an account matches, we send a reset link.")
    y=tabs(x,y,w,TABS,'Forgot password')
    if success: y=banner(x,y,w,success,'success')
    y=field(x,y,w,"Email or username","name@example.com")
    y=button(x,y,w,"Send reset link")
    return footer_line(x,y,w,"Remembered it? ","Log in")

def google(x,y,w):
    rect(x,y,w,44,bg=WHITE,stroke=LINE,radius=ROUND_CTRL,ss='dashed')
    label='Continue with Google'; tw=line_text_width(label,15)
    text(x+(w-tw)/2,y+14,label,15,BODY,w=tw)
    return y+44+SP*2

def section(y,title,sub=None):
    text(0,y,title,22,INK)
    if sub: text(0,y+30,sub,13,MUTED); return y+64
    return y+40

def caption(x,y,s): text(x,y,s,13,GREY_NOTE)

def build():
    Y=0
    text(0,Y,"Donor sign-in · design system and screens",28,INK); Y+=44
    text(0,Y,"Donation form v2, Free plugin. Tokens are the CSS fallbacks in assets/css/donation-form-v2.css. SPEC = designed, not built.",13,MUTED); Y+=44

    # 1. Desktop screens
    Y=section(Y,"1. Desktop screens (≥768px)","Popup card 400px over the form. Opened from 'Log in to fill in your details' or the reward Log in row.")
    cy=Y+28
    cols=[0,440,880,1320]
    caption(cols[0],Y,"Log in · default")
    caption(cols[1],Y,"Log in · error (invalid_credentials)")
    caption(cols[2],Y,"Register · default")
    caption(cols[3],Y,"Register · inline error (PROPOSED)")
    b1=card(cols[0],cy,400,"Donor account",b_login)
    b2=card(cols[1],cy,400,"Donor account",b_login,error="Sample copy: incorrect username or password. Typed values kept.")
    b3=card(cols[2],cy,400,"Donor account",b_register)
    b4=card(cols[3],cy,400,"Donor account",b_register,inline="Enter a valid email address.")
    Y=max(b1,b2,b3,b4)+64
    caption(cols[0],Y,"Forgot password · default")
    caption(cols[1],Y,"Forgot password · sent (same reply for any input)")
    cy2=Y+28
    b5=card(cols[0],cy2,400,"Donor account",b_forgot)
    b6=card(cols[1],cy2,400,"Donor account",b_forgot,success="If an account matches, a reset link is on its way. Check your inbox.")
    Y=max(b5,b6)+80

    # 2. Mobile screens
    Y=section(Y,"2. Mobile screens (<768px)","Full-screen sheet. Targets 44px minimum, submit 48px. Fields stack in one column.")
    my=Y+28
    mcols=[0,440,880,1320]
    names=["Log in · default","Register · default","Forgot password · default","Register · inline error (PROPOSED)"]
    for i,nm in enumerate(names):
        caption(mcols[i],Y,nm)
        rect(mcols[i],my,390,844,bg=SURFACE,stroke=LINE,radius=ROUND_CARD)
        if i==0: card(mcols[i]+16,my+56,358,"Donor account",b_login)
        if i==1: card(mcols[i]+16,my+56,358,"Donor account",b_register,mobile=True)
        if i==2: card(mcols[i]+16,my+56,358,"Donor account",b_forgot)
        if i==3: card(mcols[i]+16,my+56,358,"Donor account",b_register,mobile=True,inline="Enter a valid email address.")
    Y=my+844+80

    # 3. Context: popup over the donation form
    Y=section(Y,"3. Context: popup over the form","Frost layer dims the form behind the popup. Escape closes the popup only.")
    cx,cyy,W,H=0,Y,1000,640
    rect(cx,cyy,W,H,bg=WHITE,stroke=LINE,radius=ROUND_CARD)
    rect(cx+24,cyy+24,300,240,bg=SURFACE,stroke=LINE,radius=ROUND_CTRL)
    text(cx+40,cyy+40,"Campaign card\n(image, title, progress)",14,MUTED)
    rect(cx+340,cyy+24,636,592,bg=WHITE,stroke=LINE,radius=ROUND_CTRL)
    text(cx+360,cyy+40,"Donation form",16,INK)
    text(cx+360,cyy+72,"Your information\nFull name · readonly after login\nEmail · readonly after login\nMessage\nAnonymous donation\n\nAlready donated before?  Log in to fill in your details",14,MUTED)
    fr=base('rectangle',cx,cyy,W,H,stroke=LINE,bg=PAPER,round_=ROUND_CARD)
    fr['opacity']=55; fr['strokeStyle']='dashed'; els.append(fr)
    text(cx+12,cyy+12,"frost: paper at 55% + blur 10px (backdrop-filter)",12,GREY_NOTE)
    card(cx+300,cyy+60,400,"Donor account",b_login)
    Y=cyy+H+80

    # 4. Components
    Y=section(Y,"4. Components","Shared parts for every screen. Use these names in the build.")
    c1=Y; text(0,c1,"Tabs (segmented, active = paper pill)",13,MUTED); c1=tabs(0,c1+22,400,TABS,'Log in')
    text(0,c1,"Fields: default · filled · error",13,MUTED); c1+=22
    c1=field(0,c1,400,"Email or username","name@example.com")
    c1=field(0,c1,400,"Email or username","name@example.com",value="ann@example.com")
    c1=field(0,c1,400,"Email or username","name@example.com",error="Enter a valid email address.")
    c2=Y; text(440,c2,"Buttons: primary · secondary · disabled",13,MUTED); c2+=22
    c2=button(440,c2,400,"Log in","primary")
    c2=button(440,c2,400,"Cancel","secondary")
    c2=button(440,c2,400,"Creating account…","disabled")
    text(440,c2,"Checkbox and link",13,MUTED); c2+=22
    c2=check_row(440,c2,400,"Keep me logged in",link="Forgot password?")
    text(440,c2,"Divider and Google",13,MUTED); c2+=22
    c2=divider(440,c2,400)
    c2=google(440,c2,400)
    c3=Y; text(880,c3,"Banners",13,MUTED); c3+=22
    c3=banner(880,c3,400,"Incorrect username or password. Typed values kept.",'error')
    c3=banner(880,c3,400,"If an account matches, a reset link is on its way.",'success')
    text(880,c3,"Type and spacing",13,MUTED); c3+=22
    c3+=para(880,c3,"Title 22 · Donor account",22,400,INK)+8
    c3+=para(880,c3,"Label 14 · Email address",14,400,BODY)+8
    c3+=para(880,c3,"Body 14 · muted helper text, 12 for errors",14,400,MUTED)+8
    c3+=para(880,c3,"Submit 16 semibold · Log in",16,400,INK)+8
    c3+=para(880,c3,"Spacing on an 8px grid: 8, 16, 24. Card padding 24. Control 44px, submit 48px. Radius: card 12, control 8, tabs pill.",13,400,MUTED)
    Y=max(c1,c2,c3)+80

    # 5. Flows
    Y=section(Y,"5. Flows","Left to right. The last box is the success state where one applies.")
    def flow(y,label,steps,success_last=True):
        text(0,y,label,16,INK); yy=y+30; x=0
        for i,s in enumerate(steps):
            last=i==len(steps)-1
            bg=SUCCESS_TINT if (last and success_last) else (SURFACE if i else WHITE)
            rect(x,yy,230,104,bg=bg,stroke=LINE,radius=ROUND_CTRL)
            para(x+12,yy+12,s,13,206)
            if not last: arrow(x+230,yy+52,56,0)
            x+=286
        return yy+104+48
    Y=flow(Y,"Log in",["Open popup from 'Log in to fill in your details' or the reward Log in row","Log in tab; first field focused","Submit → POST giftflow_donor_auth_login with the auth nonce","Success: session payload → donor fields fill and lock, nonces replaced","Failure: banner in the panel, typed values kept"])
    Y=flow(Y,"Register (only when Anyone can register is on)",["Open the Register tab","Fill email, first and last name, password","Submit → POST giftflow_donor_auth_register","Server: throttle, validate, email free, create giftflow_donor user, link donor","Sign in, return session payload → form fills and locks"])
    Y=flow(Y,"Google sign-in (login or register)",["Click Continue with Google; Google popup returns an ID token","POST giftflow_donor_auth_google with the auth nonce and the token","Server: signature, iss, aud = Client ID, exp, nonce, email_verified","Email lookup: donor → sign in; staff → refuse; none → create donor, no password","Return session payload → form fills and locks, same as password login"])
    Y=flow(Y,"Forgot password",["Open the Forgot password tab","Enter email or username, submit","Submit → POST giftflow_donor_auth_lost_password","Server answers the same way whether or not an account exists","Mail goes only to a matching account; panel shows the sent message"],success_last=False)

    # 6. States table
    Y=section(Y,"6. States and errors","Code column = endpoint error code. PROPOSED rows are design proposals, not in the code yet.")
    cols=[(0,200),(212,260),(484,420),(916,300)]
    def row(y,cells,bg=WHITE):
        idx=len(els); hmax=0
        for (cx,cw),cell in zip(cols,cells):
            hmax=max(hmax,para(cx+12,y+10,cell,13,cw-24))
        h=hmax+20
        els.insert(idx,base('rectangle',0,y,1216,h,stroke=LINE_SOFT,bg=bg,round_=ROUND_CTRL))
        return y+h+8
    Y=row(Y,["State","Trigger","What the user sees","Code / status"],SURFACE)
    srows=[
     ["Idle","Form opened","Empty fields. Log in disabled until both fields have text.","—"],
     ["Submitting","Submit","Button 'Logging in…', disabled. Fields ignored until reply.","—"],
     ["Invalid credentials","Wrong password or unknown account","Same banner for both. Values kept, password cleared.","invalid_credentials"],
     ["Throttled","5 failed attempts in 15 minutes","Banner 'Too many attempts…'. Submit disabled until reset.","429 throttled"],
     ["Network","Request fails","Banner 'The connection failed…'. Values kept.","network"],
     ["Signed in","Successful login or register","Panel closes. Donor fields fill and lock. Log in prompt removed.","session payload"],
     ["Register: invalid email","Bad email","Banner now. PROPOSED: inline under Email.","invalid_email"],
     ["Register: weak password","Under 8 characters","Banner now. PROPOSED: inline under Password.","weak_password"],
     ["Register: email exists","Email already registered","Banner now. PROPOSED: banner with a Log in button that keeps the email.","email_exists"],
     ["Registration closed","Anyone can register is off","Register tab hidden. Direct call returns the banner.","registration_disabled"],
     ["Forgot: sent","Any submit","Same sent message for every input. No account hint.","200 always"],
     ["Google: invalid token","Bad signature, aud, exp or nonce","Banner 'Google sign-in failed. Try again.'","google_invalid_token"],
     ["Google: unverified email","email_verified is false","Banner 'Your Google email is not verified.'","google_unverified_email"],
     ["Google: staff account","Email belongs to a non-donor account","Banner 'Log in with your password.' Never linked.","google_staff_account"],
     ["Google: button hidden","Disabled or no Client ID saved","No button shown. Warning in settings.","—"],
    ]
    for r in srows: Y=row(Y,r)
    Y+=48

    # 7. Tokens
    Y=section(Y,"7. Tokens","Fallback values from donation-form-v2.css. Live theme presets override them: contrast→ink, base→paper, surface, paragraph→muted, primary→accent, secondary→success.")
    sw=[("paper",PAPER),("surface",SURFACE),("line",LINE),("muted",MUTED),("ink",INK),("accent",ACCENT),("success",SUCCESS),("danger",DANGER)]
    for i,(nm,hx) in enumerate(sw):
        x=i*150
        rect(x,Y,130,72,bg=hx,stroke=LINE,radius=ROUND_CTRL)
        text(x,Y+80,nm,14,INK); text(x,Y+100,hx,12,MUTED)
    Y+=140

    # 8. Open items
    Y=section(Y,"8. Open items and specs (not implemented)")
    boxes=[
     ("1. Register tab hidden  [OPEN]","users_can_register is off on beplus-adons-dev.local, so the form returns canRegister false. Action: Settings > General > Membership > Anyone can register, then Save.",DANGER_TINT),
     ("2. Google sign-in  [SPEC]","Continue with Google under the divider on both Log in and Register. Flow: ID token → giftflow_donor_auth_google → verify → donor: sign in, staff: refuse, none: create donor with no password → same session payload.",SUCCESS_TINT),
     ("3. Google server checks  [SPEC]","Verify signature, iss, aud (= Client ID) and exp. Require email_verified, else google_unverified_email. No linking to admin or shop manager accounts. Rate limit like login. Never log the token.",SUCCESS_TINT),
     ("4. Google config  [DECIDED]","Settings > Options with API Keys > Google sign-in. Option giftflow_options_with_api_keys_options, sub-key google_login: enabled checkbox + Client ID (Web application). No secret needed. Add the local and production origins in Google Cloud.",SURFACE),
     ("5. Decisions before build  [OPEN]","Inline errors for email and password (PROPOSED). Show/hide password toggle. First and last name required in UI but not on the server. Consent checkbox or privacy link: not in code.",SURFACE),
     ("6. Test plan  [SPEC]","PHPUnit: Google checks with a stubbed verifier (bad aud, expired, unverified email, admin refused). Browser: login, register, forgot on desktop and mobile; Enter submits, Escape closes, focus returns to trigger.",SURFACE),
    ]
    BW,BH,G=380,220,40
    for i,(t,b,bg) in enumerate(boxes):
        x=(i%3)*(BW+G); y=Y+(i//3)*(BH+G)
        rect(x,y,BW,BH,bg=bg,stroke=LINE,radius=ROUND_CARD)
        text(x+16,y+16,t,16,INK,w=BW-32)
        para(x+16,y+50,b,13,BW-32)
    return Y+2*BH+G

end=build()
doc={"type":"excalidraw","version":2,"source":"claude-design","elements":els,"appState":{"viewBackgroundColor":"#ffffff"},"files":{}}
open('sign-in-ui.excalidraw','w',encoding='utf-8').write(json.dumps(doc,ensure_ascii=False,indent=1))

# overlap check between text boxes (estimated widths; advisory)
ts=[e for e in els if e['type']=='text']
over=[]
for i in range(len(ts)):
    a=ts[i]
    for b in ts[i+1:]:
        if a['x']<b['x']+b['width'] and b['x']<a['x']+a['width'] and a['y']<b['y']+b['height'] and b['y']<a['y']+a['height']:
            over.append((a['text'][:28],b['text'][:28]))
print('elements',len(els),'texts',len(ts),'text overlaps',len(over),'end y',end)
for o in over[:12]: print('  ',o)
