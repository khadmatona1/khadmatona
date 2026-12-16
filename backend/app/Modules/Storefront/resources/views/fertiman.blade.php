@php
    $asset = fn (string $file) => asset('storefront/fertiman/'.$file);
    $defaultPack = $packs[$defaultPackKey];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>FertiMen · مكمل غذائي طبيعي للراجل · الخلاص عند الاستلام</title>
<meta name="description" content="FertiMen من BIOFERT: مكمل غذائي طبيعي للراجل، منتوج مغربي. اطلب دابا وخلص ملي توصلك.">
<meta name="theme-color" content="#01245A">
<meta property="og:title" content="FertiMen · مكمل غذائي طبيعي للراجل">
<meta property="og:description" content="منتوج مغربي · الخلاص عند الاستلام">
<meta property="og:image" content="{{ $asset('hero.webp') }}">
<link rel="preload" href="{{ $asset('cairo-arabic-800-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="{{ $asset('hero.webp') }}" as="image">
<style>
@font-face{font-family:Cairo;font-weight:700;font-display:swap;src:url({{ $asset('cairo-arabic-700-normal.woff2') }}) format('woff2')}
@font-face{font-family:Cairo;font-weight:800;font-display:swap;src:url({{ $asset('cairo-arabic-800-normal.woff2') }}) format('woff2')}
@font-face{font-family:Cairo;font-weight:900;font-display:swap;src:url({{ $asset('cairo-arabic-900-normal.woff2') }}) format('woff2')}
@font-face{font-family:Tajawal;font-weight:500;font-display:swap;src:url({{ $asset('tajawal-arabic-500-normal.woff2') }}) format('woff2')}
@font-face{font-family:Tajawal;font-weight:700;font-display:swap;src:url({{ $asset('tajawal-arabic-700-normal.woff2') }}) format('woff2')}
:root{--navy:#01245A;--pink:#E63374;--sky:#1DADEA;--ink:#14213d;--muted:#5b6478;--bg:#f5f8fc;--line:#dde5f0;--ok:#16a34a}
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:Tajawal,Cairo,system-ui,sans-serif;font-weight:500;color:var(--ink);background:var(--bg);line-height:1.6;padding-bottom:84px;-webkit-font-smoothing:antialiased}
h1,h2,h3,.btn,.price{font-family:Cairo,Tajawal,sans-serif}
img{max-width:100%;display:block}
.wrap{max-width:560px;margin:0 auto;padding:0 16px}
.topbar{background:var(--navy);color:#fff;text-align:center;font-size:14px;font-weight:700;padding:8px 12px}
.topbar b{color:#7fd6ff}
header.brand{display:flex;align-items:center;justify-content:center;padding:10px 0 4px}
header.brand img{height:54px;width:auto}
.hero{position:relative;border-radius:22px;overflow:hidden;background:#1b1f3a;margin-top:6px}
.hero img{width:100%;aspect-ratio:1/1;object-fit:cover}
.hero .shade{position:absolute;inset:auto 0 0 0;padding:70px 18px 18px;background:linear-gradient(transparent,rgba(1,20,55,.92) 45%);color:#fff}
.hero h1{font-size:30px;font-weight:900;line-height:1.25}
.hero h1 span{color:#7fd6ff}
.hero p{font-size:17px;margin-top:6px;opacity:.95}
.chips{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 4px}
.chip{background:#fff;border:1px solid var(--line);border-radius:999px;padding:6px 12px;font-size:14px;font-weight:700;color:var(--navy)}
.btn{display:block;width:100%;border:0;border-radius:14px;background:var(--pink);color:#fff;font-size:21px;font-weight:900;padding:15px 18px;text-align:center;text-decoration:none;cursor:pointer;box-shadow:0 8px 22px rgba(230,51,116,.35)}
.btn:active{transform:translateY(1px)}
.btn small{display:block;font-size:13px;font-weight:700;opacity:.9}
.btn[disabled]{opacity:.6;cursor:wait}
section{margin-top:26px}
h2{font-size:23px;font-weight:900;color:var(--navy);margin-bottom:12px;line-height:1.35}
.card{background:#fff;border:1px solid var(--line);border-radius:20px;padding:18px;box-shadow:0 6px 24px rgba(1,36,90,.06)}
#order h2{text-align:center}
.packs{display:grid;gap:10px}
.pack{position:relative;display:flex;align-items:center;gap:12px;border:2px solid var(--line);border-radius:16px;padding:12px;cursor:pointer;background:#fff;transition:border-color .15s,background .15s}
.pack input{position:absolute;opacity:0;pointer-events:none}
.pack .thumbs{display:flex;flex-shrink:0}
.pack .thumbs{position:relative}
.pack .thumbs img{width:46px;height:56px;object-fit:contain;border-radius:8px}
.pack .thumbs img+img{margin-inline-start:-16px}
.pack .thumbs b{position:absolute;bottom:-4px;left:-4px;background:var(--navy);color:#fff;font-family:Cairo,sans-serif;font-size:12px;border-radius:999px;padding:0 6px}
.pack .txt{flex:1;min-width:0}
.pack .txt strong{display:block;white-space:nowrap;font-family:Cairo,sans-serif;font-weight:800;font-size:18px;color:var(--navy)}
.pack .txt span{font-size:14px;color:var(--muted)}
.pack .price{text-align:left;font-weight:900;font-size:19px;color:var(--navy);white-space:nowrap}
.pack .price del{display:block;font-size:14px;font-weight:700;color:#9aa3b5}
.pack .badge{position:absolute;top:-11px;left:12px;background:var(--pink);color:#fff;font-size:12px;font-weight:800;border-radius:999px;padding:2px 10px;font-family:Cairo,sans-serif}
.pack .tick{width:22px;height:22px;border-radius:50%;border:2px solid var(--line);flex-shrink:0;display:grid;place-items:center}
.pack.on{border-color:var(--pink);background:#fff6fa}
.pack.on .tick{border-color:var(--pink);background:var(--pink)}
.pack.on .tick:after{content:"";width:8px;height:8px;border-radius:50%;background:#fff}
.fields{display:grid;gap:12px;margin-top:16px}
label.f{display:block;font-weight:700;font-size:15px;color:var(--navy)}
label.f em{font-style:normal;color:var(--muted);font-weight:500;font-size:13px}
.f input{width:100%;margin-top:5px;border:1.5px solid var(--line);border-radius:12px;padding:13px 14px;font:inherit;font-size:17px;background:#fbfdff;color:var(--ink)}
.f input:focus{outline:0;border-color:var(--sky);box-shadow:0 0 0 3px rgba(29,173,234,.18)}
.f input.bad{border-color:#e11d48;background:#fff5f6}
.err{color:#e11d48;font-size:13px;font-weight:700;margin-top:3px;display:none}
.f input.bad + .err{display:block}
.total{display:flex;justify-content:space-between;align-items:center;border-top:1px dashed var(--line);margin-top:16px;padding-top:12px;font-weight:800;font-size:17px}
.total b{font-family:Cairo,sans-serif;font-size:24px;color:var(--pink)}
.cod{display:flex;align-items:center;gap:8px;justify-content:center;font-size:14px;color:var(--muted);margin:10px 0 12px;font-weight:700}
.formerr{display:none;background:#fff1f2;color:#be123c;border-radius:12px;padding:10px 12px;font-weight:700;font-size:14px;margin-bottom:10px}
.done{display:none;text-align:center}
.done .big{width:64px;height:64px;border-radius:50%;background:#dcfce7;color:var(--ok);display:grid;place-items:center;margin:0 auto 10px;font-size:34px;font-weight:900}
.done h2{color:var(--ok)}
.done p{font-size:17px}
.steps{display:grid;gap:10px}
.step{display:flex;gap:12px;align-items:flex-start;background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px}
.step .n{width:34px;height:34px;border-radius:50%;background:var(--navy);color:#fff;font-family:Cairo,sans-serif;font-weight:900;display:grid;place-items:center;flex-shrink:0}
.step strong{display:block;font-family:Cairo,sans-serif;font-weight:800;color:var(--navy)}
.step span{font-size:15px;color:var(--muted)}
.why{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.why div{background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px;font-size:15px}
.why strong{display:block;font-family:Cairo,sans-serif;font-weight:800;color:var(--navy);font-size:16px}
.why i{font-style:normal;font-size:24px}
.product{display:flex;gap:14px;align-items:center}
.product img{width:120px;flex-shrink:0;border-radius:14px}
.product p{font-size:16px}
details{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;margin-bottom:8px}
summary{cursor:pointer;font-family:Cairo,sans-serif;font-weight:800;color:var(--navy);list-style:none}
summary::-webkit-details-marker{display:none}
summary:before{content:"+";display:inline-block;width:20px;color:var(--pink);font-weight:900}
details[open] summary:before{content:"–"}
details p{margin-top:6px;color:var(--muted);font-size:15px}
footer{margin-top:28px;text-align:center;font-size:13px;color:var(--muted);padding:18px 16px 8px;border-top:1px solid var(--line)}
footer .warn{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px;margin-bottom:10px;color:var(--ink)}
footer a{color:var(--navy)}
.sticky{position:fixed;inset:auto 0 0 0;padding:10px 16px calc(10px + env(safe-area-inset-bottom));background:rgba(255,255,255,.96);border-top:1px solid var(--line);backdrop-filter:blur(6px);z-index:20;transition:transform .2s}
.sticky.hide{transform:translateY(110%)}
.sticky .btn{max-width:528px;margin:0 auto;font-size:19px;padding:12px}
.wa{display:block;text-align:center;margin-top:12px;font-weight:700;color:var(--navy);font-size:15px}
</style>
@if ($pixelId)
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
fbq('init','{{ $pixelId }}');
fbq('track','PageView');
fbq('track','ViewContent',{content_name:'FertiMen',content_category:'fertiman',currency:'MAD',value:{{ $defaultPack['price'] }}});
</script>
@endif
</head>
<body>
<div class="topbar">💵 <b>الخلاص عند الاستلام</b> · التوصيل حتى لباب الدار</div>
<div class="wrap">
  <header class="brand"><img src="{{ $asset('logo.webp') }}" alt="BIOFERT" width="140" height="146"></header>

  <div class="hero">
    <img src="{{ $asset('hero.webp') }}" alt="FertiMen من BIOFERT" width="720" height="720" fetchpriority="high">
    <div class="shade">
      <h1>FertiMen<br><span>مكمل غذائي طبيعي للراجل</span></h1>
      <p>كيساهم فالحفاظ على المستوى العادي ديال التستوستيرون وكيدعم صحة وخصوبة الراجل.</p>
    </div>
  </div>

  <div class="chips">
    <span class="chip">🇲🇦 منتوج مغربي</span>
    <span class="chip">🌿 مكونات طبيعية</span>
    <span class="chip">🔬 مختبر فمراكش</span>
    <span class="chip">💵 خلص ملي توصلك</span>
  </div>

  <a class="btn" href="#order" data-cta>اطلب دابا<small>الخلاص عند الاستلام</small></a>

  <section id="order">
    <div class="card">
      <form id="orderForm" novalidate>
        <h2>اختار العرض ديالك</h2>
        <div class="packs">
          @foreach ($packs as $key => $pack)
            <label class="pack{{ $key === $defaultPackKey ? ' on' : '' }}">
              <input type="radio" name="pack" value="{{ $key }}" data-price="{{ $pack['price'] }}" @checked($key === $defaultPackKey)>
              @if ($pack['badge'])<span class="badge">{{ $pack['badge'] }}</span>@endif
              <span class="tick"></span>
              <span class="thumbs">
                @foreach ($pack['items'] as $product => $qty)
                  <img src="{{ $asset($product.'-bottle.webp') }}" alt="" width="46" height="56" loading="lazy">
                @endforeach
                @if (array_sum($pack['items']) > 1 && count($pack['items']) === 1)<b>×{{ array_sum($pack['items']) }}</b>@endif
              </span>
              <span class="txt"><strong>{{ $pack['label'] }}</strong><span>{{ $pack['sub'] }}</span></span>
              <span class="price">{{ $pack['price'] }} درهم<br>@if ($pack['old_price'] && $pack['old_price'] > $pack['price'])<del>{{ $pack['old_price'] }} درهم</del>@endif</span>
            </label>
          @endforeach
        </div>

        <div class="fields">
          <label class="f">الاسم الكامل
            <input name="name" autocomplete="name" required maxlength="80" placeholder="مثلا: يوسف العلوي">
            <span class="err">كتب السمية ديالك</span>
          </label>
          <label class="f">رقم الهاتف
            <input name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" placeholder="06 XX XX XX XX" dir="ltr" style="text-align:right">
            <span class="err">رقم الهاتف خاصو يكون مغربي (06 ولا 07…)</span>
          </label>
          <label class="f">المدينة
            <input name="city" list="cities" autocomplete="address-level2" required maxlength="60" placeholder="مثلا: الدار البيضاء">
            <span class="err">كتب المدينة</span>
          </label>
          <label class="f">العنوان <em>(اختياري، نقدرو ناخدوه منك فالتلفون)</em>
            <input name="address" autocomplete="street-address" maxlength="200" placeholder="الحي، الزنقة، الرقم">
          </label>
        </div>
        <datalist id="cities">
          @foreach (['الدار البيضاء','الرباط','مراكش','فاس','طنجة','أكادير','مكناس','وجدة','القنيطرة','تطوان','سلا','تمارة','المحمدية','الجديدة','آسفي','بني ملال','خريبكة','سطات','برشيد','الناظور','العرائش','القصر الكبير','خنيفرة','تازة','الحسيمة','ورزازات','الراشيدية','تارودانت','إنزكان','أيت ملول','الصويرة','كلميم','العيون','الداخلة','بركان','تاوريرت','سيدي قاسم','سيدي سليمان','الفقيه بن صالح','قلعة السراغنة','وزان','شفشاون','الفنيدق','مرتيل','إفران','أزرو','ميدلت','زاكورة','تنغير','بنسليمان','بوزنيقة','اليوسفية','ابن جرير','الصخيرات'] as $city)
            <option value="{{ $city }}">
          @endforeach
        </datalist>

        <div class="total"><span>المجموع</span><b id="total">{{ $defaultPack['price'] }} درهم</b></div>
        <div class="cod">🔒 ما كتخلص والو دابا · كتخلص غير ملي توصلك السلعة</div>
        <div class="formerr" id="formErr"></div>
        <button class="btn" type="submit" id="submitBtn">أكد الطلب ديالي<small>غادي نعيطو ليك باش نأكدو</small></button>
        @if ($whatsapp)
          <a class="wa" href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('السلام، بغيت نسول على FertiMen (REF: SITE)') }}" target="_blank" rel="noopener">عندك سؤال؟ تواصل معانا فالواتساب 💬</a>
        @endif
      </form>

      <div class="done" id="done">
        <div class="big">✓</div>
        <h2>توصلنا بالطلب ديالك، شكرا!</h2>
        <p>غادي نعيطو ليك فأقرب وقت باش نأكدو معاك الطلب والعنوان. خلي التلفون ديالك قريب منك 📞</p>
      </div>
    </div>
  </section>

  <section>
    <h2>علاش FertiMen؟</h2>
    <div class="product card">
      <img src="{{ $asset('fertiman-bottle.webp') }}" alt="علبة FertiMen" width="120" height="126" loading="lazy">
      <p>FertiMen مكمل غذائي مصنوع فالمغرب، فيه مكونات طبيعية مختارة باش تدعم صحة الراجل وخصوبتو. ماشي دوا، وما كيعوضش استشارة الطبيب.</p>
    </div>
    <div class="why" style="margin-top:10px">
      <div><i>🇲🇦</i><strong>صنع فالمغرب</strong>مختبر مغربي فمراكش</div>
      <div><i>🌿</i><strong>طبيعي</strong>مكونات طبيعية فكبسولات</div>
      <div><i>💵</i><strong>الخلاص عند الاستلام</strong>ما كتخلص حتى توصلك</div>
      <div><i>📞</i><strong>متابعة</strong>فريق كيجاوبك على أسئلتك</div>
    </div>
  </section>

  <section>
    <h2>كيفاش كتطلب؟</h2>
    <div class="steps">
      <div class="step"><span class="n">1</span><div><strong>عمر الفورمولير</strong><span>اختار العرض وكتب السمية والتلفون والمدينة.</span></div></div>
      <div class="step"><span class="n">2</span><div><strong>كنعيطو ليك</strong><span>الفريق ديالنا كيتصل بيك باش يأكد الطلب والعنوان.</span></div></div>
      <div class="step"><span class="n">3</span><div><strong>كتوصلك وكتخلص</strong><span>كتخلص كاش للموزع ملي كتوصلك السلعة.</span></div></div>
    </div>
  </section>

  <section>
    <h2>أسئلة كتطرح بزاف</h2>
    <details><summary>واش FertiMen دوا؟</summary><p>لا. FertiMen مكمل غذائي، ماشي دوا. إلا كنتي كتاخد شي دوا ولا عندك مشكل صحي، استشير الطبيب ديالك قبل ما تستعملو.</p></details>
    <details><summary>كيفاش كنخلص؟</summary><p>كتخلص كاش ملي توصلك السلعة. ما كتخلص حتى درهم فالموقع.</p></details>
    <details><summary>كيفاش كنستعملو؟</summary><p>طريقة الاستعمال مكتوبة على العلبة، والفريق ديالنا كيشرحها ليك فالتلفون ملي كنأكدو الطلب.</p></details>
    <details><summary>شحال كتاخد مدة التوصيل؟</summary><p>ملي كنأكدو معاك الطلب كنصيفطوه مع شركة التوصيل، وكيتصل بيك الموزع قبل ما يجي.</p></details>
    <details><summary>واش كاين باك للزوجين؟</summary><p>إيه، باك الكوبل فيه FertiMen للراجل و BellaFert للمرا بثمن أحسن.</p></details>
  </section>

  <a class="btn" href="#order" data-cta style="margin-top:22px">اطلب FertiMen دابا<small>الخلاص عند الاستلام</small></a>
</div>

<footer>
  <div class="warn">⚠️ مكمل غذائي، ماشي دوا. ما كيعوضش نظام غذائي متوازن ونمط حياة صحي. ما كيتستعملش بلا استشارة الطبيب إلا كنتي كتاخد دوا ولا عندك مشكل صحي.</div>
  BIOFERT © {{ date('Y') }}
</footer>

<div class="sticky" id="sticky"><a class="btn" href="#order" data-cta>اطلب دابا · الخلاص عند الاستلام</a></div>

<script>
(function(){
  var form=document.getElementById('orderForm'),total=document.getElementById('total'),err=document.getElementById('formErr'),btn=document.getElementById('submitBtn');
  var started=false,sent=false;
  function fbq_(){if(window.fbq){fbq.apply(null,arguments)}}
  function cookie(n){var m=document.cookie.match('(?:^|; )'+n+'=([^;]*)');return m?decodeURIComponent(m[1]):''}
  function uuid(){return (crypto.randomUUID?crypto.randomUUID():Date.now().toString(36)+Math.random().toString(36).slice(2))}
  var qs=new URLSearchParams(location.search);
  // Keep the ad click id and UTMs for the whole visit, even after an in-page navigation.
  ['fbclid','utm_source','utm_medium','utm_campaign','utm_content','utm_term'].forEach(function(k){var v=qs.get(k);if(v){try{sessionStorage.setItem('sf_'+k,v)}catch(e){}}});
  function kept(k){try{return sessionStorage.getItem('sf_'+k)||''}catch(e){return ''}}
  var landedAt=Math.floor(Date.now()/1000);
  function fbc(){var c=cookie('_fbc');if(c)return c;var id=kept('fbclid');return id?'fb.1.'+(landedAt*1000)+'.'+id:''}

  function selected(){return form.querySelector('input[name=pack]:checked')}
  form.querySelectorAll('input[name=pack]').forEach(function(r){r.addEventListener('change',function(){
    form.querySelectorAll('.pack').forEach(function(p){p.classList.toggle('on',p.contains(selected()))});
    total.textContent=r.dataset.price+' درهم';start();
  })});
  function start(){if(started)return;started=true;var p=selected();fbq_('track','InitiateCheckout',{currency:'MAD',value:+p.dataset.price,content_ids:[p.value]})}
  form.addEventListener('focusin',start);

  function normPhone(v){v=(v||'').replace(/[^\d+]/g,'');if(v.indexOf('+212')===0)v='0'+v.slice(4);else if(v.indexOf('00212')===0)v='0'+v.slice(5);else if(v.indexOf('212')===0&&v.length===12)v='0'+v.slice(3);return v}
  function check(){
    var ok=true,f=form.elements;
    [['name',function(v){return v.trim().length>=2}],['phone',function(v){return /^0[5-7]\d{8}$/.test(normPhone(v))}],['city',function(v){return v.trim().length>=2}]].forEach(function(c){
      var el=f[c[0]],good=c[1](el.value);el.classList.toggle('bad',!good);if(!good&&ok){el.focus();ok=false}
    });
    return ok;
  }
  form.addEventListener('submit',function(e){
    e.preventDefault();err.style.display='none';
    if(sent||!check())return;
    var p=selected(),f=form.elements,eventId=uuid();
    btn.disabled=true;sent=true;
    var body={brand:'fertiman',pack:p.value,name:f.name.value.trim(),phone:normPhone(f.phone.value),city:f.city.value.trim(),address:f.address.value.trim(),
      event_id:eventId,event_source_url:location.href,fbp:cookie('_fbp'),fbc:fbc(),fbclid:kept('fbclid'),
      utm_source:kept('utm_source'),utm_medium:kept('utm_medium'),utm_campaign:kept('utm_campaign'),utm_content:kept('utm_content'),utm_term:kept('utm_term')};
    fetch('/api/v1/storefront/orders',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(body)})
      .then(function(r){return r.json().then(function(j){return {ok:r.ok,j:j}})})
      .then(function(res){
        if(!res.ok){throw new Error((res.j&&res.j.message)||'error')}
        fbq_('track','Lead',{currency:'MAD',value:+p.dataset.price,content_ids:[p.value]},{eventID:eventId});
        form.style.display='none';document.getElementById('done').style.display='block';
        document.getElementById('sticky').classList.add('hide');
        document.getElementById('order').scrollIntoView({behavior:'smooth'});
      })
      .catch(function(){sent=false;btn.disabled=false;err.textContent='وقع مشكل فالإرسال. عاود جرب، ولا تواصل معانا فالواتساب.';err.style.display='block'});
  });

  // Hide the sticky button while the order form is on screen.
  var sticky=document.getElementById('sticky');
  if('IntersectionObserver' in window){new IntersectionObserver(function(es){sticky.classList.toggle('hide',es[0].isIntersecting)},{threshold:.15}).observe(document.getElementById('order'))}
})();
</script>
</body>
</html>
