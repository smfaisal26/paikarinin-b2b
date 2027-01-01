{{-- Landing page for ads: self-contained styles, so it can go live without a new asset build. --}}
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Digital Skill: ৯০ দিনের বাংলা কোর্স</title>
<meta name="description" content="৯০ দিনে মাইন্ডসেট, ফেসবুক প্রোফাইল, AI ও অনলাইন ব্যবসা শিখুন বাংলায়। শুরু করুন ফ্রি অনলাইন সেমিনার দিয়ে।">
<meta property="og:title" content="৯০ দিনে ডিজিটাল স্কিল শিখুন, বাড়তি আয়ের পথ গড়ুন">
<meta property="og:description" content="ফ্রি অনলাইন সেমিনারে রেজিস্ট্রেশন করুন।">
<meta property="og:image" content="{{ asset('images/landing/class.jpg') }}">
<meta name="theme-color" content="#1e1b4b">
<link rel="icon" type="image/png" href="{{ asset('images/icon-192.png') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{--deep:#1e1b4b;--indigo:#4338ca;--sun:#ffd32a;--ink:#17153b;--soft:#4b4970}
*{box-sizing:border-box;min-width:0}
html{scroll-behavior:smooth}
body{color-scheme:light;margin:0;background:#fff;color:var(--ink);font:17px/1.65 'Hind Siliguri','Noto Sans Bengali',sans-serif;overflow-x:clip}
h1,h2,h3,p,ul,ol{margin:0}ul,ol{padding:0;list-style:none}img{display:block;max-width:100%;height:auto}
h1{font-size:clamp(34px,5vw,54px);line-height:1.25;font-weight:700;text-wrap:balance}
h2{font-size:clamp(28px,3.6vw,40px);line-height:1.3;font-weight:700;text-wrap:balance}
h3{font-size:20px;line-height:1.4;font-weight:700}
a{color:inherit}a:focus-visible,button:focus-visible,summary:focus-visible,input:focus-visible{outline:3px solid #818cf8;outline-offset:2px}
.in{max-width:1180px;margin-inline:auto;padding-inline:20px}
.band{padding-block:clamp(48px,7vw,88px)}
.lead{margin-top:12px;max-width:60ch;color:var(--soft)}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:54px;padding:10px 26px;border:0;border-radius:12px;background:var(--sun);color:var(--ink);font-family:inherit;font-size:18px;font-weight:700;line-height:1.3;text-decoration:none;cursor:pointer}
.btn:hover{background:#ffdf5e}

.hero{background:var(--deep);color:#fff;overflow:hidden}
.top{display:flex;align-items:center;justify-content:space-between;gap:16px;padding-block:18px}
.brand{font-weight:700;font-size:22px;line-height:1.2;text-decoration:none}.brand small{display:block;font-weight:400;font-size:13px;color:#c7d2fe}
.top .login{padding:10px 0;color:#e0e7ff}
.split{display:grid;gap:36px;align-items:end}
.say{padding-block:16px 0}
.say p{margin-top:16px;color:#dfe2ff;font-size:18px;max-width:46ch}
.say .btn{margin-top:26px}
.say .note{margin-top:12px;font-size:15px;color:#c7d2fe}
.pic{position:relative;margin-inline:-20px}
.pic::before{content:"";position:absolute;inset:14% 0 0 12%;background:var(--sun)}
.pic img{position:relative;width:88%;aspect-ratio:19/17;object-fit:cover;object-position:60% 0}
@media(min-width:860px){.split{grid-template-columns:1.05fr 1fr}.say{padding-block:40px 80px}.pic{margin:0 calc(-1*max(20px,(100vw - 1180px)/2 + 20px)) 0 0}.pic img{width:90%;height:100%;min-height:460px}.pic{align-self:stretch}}

.stairs{margin-top:36px;display:grid;gap:8px}
.stairs li{background:var(--indigo);color:#fff;padding:16px 18px;border-radius:10px}
.stairs li:nth-child(even){background:var(--deep)}
.stairs li:last-child{background:var(--sun);color:var(--ink)}
.stairs p{margin-top:4px;font-size:15px;line-height:1.55;opacity:.92}
@media(max-width:979px){.stairs li{margin-left:calc(var(--i)*6px)}}
@media(min-width:980px){.stairs{grid-template-columns:repeat(8,minmax(0,1fr));gap:0;align-items:end;margin-top:0}.stairs li{border-radius:0;padding:18px 13px;height:calc(218px + var(--i)*34px)}.stairs h3{font-size:18px}.learn h2,.learn .lead{max-width:560px}.learn .lead{margin-bottom:-120px}.learn{padding-bottom:0}}

.day{background:#eef0ff}
.flow{margin-top:34px;display:grid;gap:28px}
.flow svg{width:56px;height:56px;color:var(--indigo)}
.flow h3{margin-top:10px}.flow p{color:var(--soft)}
@media(min-width:700px){.flow{grid-template-columns:repeat(2,1fr)}}
@media(min-width:980px){.flow{grid-template-columns:repeat(4,1fr)}}

.plain{background:var(--sun)}
.plain .in{display:grid;gap:32px}
.plain p{margin-top:14px;font-size:18px;max-width:52ch}
.fit li{padding:14px 0;border-top:2px solid var(--ink);font-weight:600;font-size:18px}
.fit li span{display:block;font-weight:400;font-size:16px}
@media(min-width:860px){.plain .in{grid-template-columns:1fr 1fr;gap:64px}}

.join{background:var(--deep);color:#fff}
.join .in{display:grid;gap:36px}
.join .lead{color:#dfe2ff}
.join ol{margin-top:26px;display:grid;gap:18px;counter-reset:n}
.join li{counter-increment:n;padding-left:52px;position:relative}
.join li::before{content:counter(n,bengali);position:absolute;left:0;top:2px;width:36px;height:36px;border-radius:50%;background:var(--sun);color:var(--ink);font-weight:700;display:grid;place-items:center}
form{background:#fff;color:var(--ink);border-radius:16px;padding:26px 22px}
form h3{font-size:22px;margin-bottom:14px}
.mb-4{margin-bottom:14px}.label{display:block;font-weight:600;font-size:16px;margin-bottom:4px}
.input{width:100%;min-height:50px;padding:10px 14px;border:1.5px solid #8b8ab0;border-radius:10px;background:#fff;color:var(--ink);font:inherit}
.input::placeholder{color:#74729a}.input[readonly]{background:#eef0ff}
.error{margin-top:4px;color:#b91c1c;font-size:15px;font-weight:600}
.same{display:flex;gap:10px;align-items:center;min-height:44px;margin-bottom:10px;font-size:16px}.same input{width:20px;height:20px;accent-color:var(--indigo);flex:none}
form .btn{width:100%}form .note{margin-top:10px;font-size:15px;color:var(--soft);text-align:center}
.trap{position:absolute;left:-9999px}
@media(min-width:860px){.join .in{grid-template-columns:1fr 460px;gap:72px;align-items:center}}

.faq{display:grid;gap:24px}
details{border-top:1px solid #c9c8e0}details:last-child{border-bottom:1px solid #c9c8e0}
summary{cursor:pointer;padding:16px 0;font-weight:600;font-size:18px}
details p{padding-bottom:18px;color:var(--soft);max-width:64ch}
@media(min-width:860px){.faq{grid-template-columns:1fr 2fr;gap:56px}}

footer{background:#121030;color:#c7d2fe;font-size:15px;padding-block:28px 100px}
footer .in{display:flex;flex-wrap:wrap;gap:8px 28px;align-items:center}footer b{color:#fff;font-size:18px;margin-right:auto}footer a{padding:8px 0}
.stick{position:fixed;inset:auto 0 0;padding:10px 16px calc(10px + env(safe-area-inset-bottom,0px));background:var(--deep);transition:transform .2s}.stick .btn{width:100%}
.stick.off{transform:translateY(110%);visibility:hidden}
@media(min-width:860px){.stick{display:none}footer{padding-block:28px}}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}.stick{transition:none}}
</style>
<x-facebook-pixel />
</head>
<body>
<header class="hero">
  <div class="in">
    <div class="top">
      <a class="brand" href="{{ route('courses.index') }}">Digital Skill<small>by Paikarinin</small></a>
      <a class="login" href="{{ route('login') }}">লগইন</a>
    </div>
    <div class="split">
      <div class="say">
        <h1>৯০ দিনে ডিজিটাল স্কিল শিখুন, বাড়তি আয়ের পথ গড়ুন</h1>
        <p>প্রতিদিন ছোট একটি বাংলা ভিডিও ক্লাস আর একটি কাজ। চাকরি, ব্যবসা বা পড়াশোনা ঠিক রেখেই শেখা যায়।</p>
        <a class="btn" href="#join">ফ্রি সেমিনারে রেজিস্ট্রেশন করুন</a>
        <p class="note">অনলাইনে, Google Meet-এ। কোনো ফি নেই।</p>
      </div>
      <div class="pic"><img src="{{ asset('images/landing/class.jpg') }}" width="950" height="850" alt="Digital Skill-এর ভিডিও ক্লাসে প্রশিক্ষক কথা বলছেন"></div>
    </div>
  </div>
</header>

<main>
<section class="band learn">
  <div class="in">
    <h2>৯০ দিনে যা যা শিখবেন</h2>
    <p class="lead">আগে নিজের ভিত, তারপর পরিচিতি, তারপর আয়। এক ধাপের ওপর আরেক ধাপ।</p>
    <ol class="stairs">
      <li style="--i:0"><h3>মাইন্ডসেট</h3><p>বড় চিন্তা আর নিয়মিত কাজ করার অভ্যাস</p></li>
      <li style="--i:1"><h3>গোল সেটিং</h3><p>বড় স্বপ্নকে প্রতিদিনের ছোট কাজে ভাগ করা</p></li>
      <li style="--i:2"><h3>ফেসবুক প্রোফাইল</h3><p>প্রোফাইল এমনভাবে সাজানো, যাতে মানুষ ভরসা পায়</p></li>
      <li style="--i:3"><h3>নেটওয়ার্কিং</h3><p>সঠিক মানুষের সাথে পরিচয় ও সুসম্পর্ক</p></li>
      <li style="--i:4"><h3>AI</h3><p>ছবি ও ভিডিও বানানো, AI-কে নিজের সহকারী করা</p></li>
      <li style="--i:5"><h3>অনলাইন ব্যবসা</h3><p>সঠিক কাস্টমার খুঁজে ঠিকভাবে শুরু করা</p></li>
      <li style="--i:6"><h3>আয়ের উৎস</h3><p>৪ থেকে ৫টি আয়ের মাধ্যম, সাথে গাইডলাইন ও টুলস</p></li>
      <li style="--i:7"><h3>মানি ম্যানেজমেন্ট</h3><p>আয়ের টাকা ধরে রাখা আর বাড়ানোর নিয়ম</p></li>
    </ol>
  </div>
</section>

<section class="band day">
  <div class="in">
    <h2>প্রতিদিনের ক্লাস যেভাবে চলে</h2>
    <ul class="flow">
      <li><svg viewBox="0 0 56 56" aria-hidden="true"><rect x="4" y="10" width="48" height="36" rx="6" fill="currentColor"/><path d="M23 19v18l15-9z" fill="#ffd32a"/></svg><h3>ভিডিও দেখুন</h3><p>ছোট ক্লাস, নিজের সুবিধামতো সময়ে।</p></li>
      <li><svg viewBox="0 0 56 56" aria-hidden="true"><rect x="10" y="4" width="36" height="48" rx="5" fill="currentColor"/><path d="M17 17h15M17 26h11" stroke="#fff" stroke-width="3" stroke-linecap="round"/><path d="M25 41l4-11 15-15 7 7-15 15z" fill="#ffd32a"/></svg><h3>কাজটা করুন</h3><p>ক্লাসের শেষে দেওয়া কাজ নিজের হাতে করা।</p></li>
      <li><svg viewBox="0 0 56 56" aria-hidden="true"><circle cx="28" cy="28" r="24" fill="currentColor"/><path d="M17 29l8 8 15-17" fill="none" stroke="#ffd32a" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></svg><h3>কুইজ দিন</h3><p>কতটা বুঝলেন, সাথে সাথেই যাচাই।</p></li>
      <li><svg viewBox="0 0 56 56" aria-hidden="true"><path d="M18 30l-5 22 15-7 15 7-5-22z" fill="#ffd32a"/><circle cx="28" cy="21" r="18" fill="currentColor"/><circle cx="28" cy="21" r="9" fill="none" stroke="#fff" stroke-width="3"/></svg><h3>সার্টিফিকেট নিন</h3><p>সব ক্লাস শেষ হলে অনলাইন সার্টিফিকেট।</p></li>
    </ul>
  </div>
</section>

<section class="band plain">
  <div class="in">
    <div>
      <h2>রাতারাতি ধনী হওয়ার কোর্স এটা নয়</h2>
      <p>এখানে অসম্ভব কোনো স্বপ্ন দেখানো হয় না। স্কিল শিখবেন, প্রতিদিন কাজ করবেন, ধৈর্য ধরবেন। ফল কতটা আসবে, তা আপনার চেষ্টা আর সময়ের ওপর নির্ভর করে।</p>
    </div>
    <ul class="fit">
      <li>চাকরিজীবী<span>বেতনের পাশাপাশি দ্বিতীয় আয়ের পথ খুঁজছেন</span></li>
      <li>শিক্ষার্থী<span>পড়ার ফাঁকে কাজে লাগার মতো স্কিল চান</span></li>
      <li>গৃহিণী<span>ঘরে থেকেই নিজের কিছু শুরু করতে চান</span></li>
      <li>ব্যবসায়ী<span>ব্যবসাকে অনলাইনে আনতে চান</span></li>
    </ul>
  </div>
</section>

<section class="band join" id="join">
  <div class="in">
    <div>
      <h2>আগে ফ্রি সেমিনারে আসুন, তারপর সিদ্ধান্ত নিন</h2>
      <p class="lead">কোর্সে কী আছে, আপনার জন্য ঠিক কি না, সেমিনারে জেনে নিন।</p>
      <ol>
        <li><h3>ফর্মটি পূরণ করুন</h3>নাম, মোবাইল আর কয়েকটি তথ্য।</li>
        <li><h3>সময় জেনে নিন</h3>আপনার নাম্বারে সেমিনারের সময় জানানো হবে।</li>
        <li><h3>মোবাইল থেকেই জয়েন করুন</h3>Google Meet-এ সরাসরি কথা শুনুন।</li>
      </ol>
    </div>
    <form method="POST" action="{{ route('seminar.store') }}">
      @csrf
      <h3>ফ্রি রেজিস্ট্রেশন</h3>
      <x-field name="name" label="নাম" required maxlength="100" autocomplete="name" />
      <x-field name="phone" label="মোবাইল নাম্বার" type="tel" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX" />
      <label class="same"><input type="checkbox" id="same-number"> এটাই আমার WhatsApp নাম্বার</label>
      <x-field name="whatsapp" label="WhatsApp নাম্বার" type="tel" required maxlength="20" inputmode="tel" placeholder="01XXXXXXXXX" />
      <x-field name="address" label="ঠিকানা" required maxlength="255" autocomplete="street-address" placeholder="এলাকা, জেলা" />
      <x-field name="occupation" label="পেশা" required maxlength="100" placeholder="যেমন: ছাত্র, চাকরি, ব্যবসা, গৃহিণী" />
      <div class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
      <button class="btn">রেজিস্ট্রেশন করুন</button>
      <p class="note">সেমিনারের তথ্য জানাতে এই নাম্বারে যোগাযোগ করা হবে।</p>
    </form>
  </div>
</section>

<section class="band">
  <div class="in faq">
    <h2>সাধারণ প্রশ্ন</h2>
    <div>
      <details open><summary>সেমিনারে কি কোনো টাকা লাগবে?</summary><p>না, সেমিনার সম্পূর্ণ ফ্রি। কোর্সে ভর্তি হবেন কি না, সেটা পরে আপনার সিদ্ধান্ত।</p></details>
      <details><summary>কোর্সের ফি কত?</summary><p>কোর্সের বর্তমান ফি ও মেয়াদ <a href="{{ route('courses.index') }}">কোর্সের পেজে</a> দেওয়া আছে।</p></details>
      <details><summary>আমি একদম নতুন, পারব?</summary><p>ক্লাসগুলো শুরু থেকে ধাপে ধাপে সাজানো, ভাষা সহজ বাংলা। প্রতিদিনের কাজটুকু করে গেলে তাল মেলানো যায়।</p></details>
      <details><summary>চাকরি বা পড়াশোনার পাশে সময় হবে?</summary><p>ক্লাস ভিডিওতে, তাই নিজের সুবিধামতো সময়ে দেখা যায়। পুরো কোর্স ছোট ছোট ৯০ ভাগে ভাগ করা।</p></details>
      <details><summary>কোর্স করলে কি আয় নিশ্চিত?</summary><p>না, আয়ের কোনো নিশ্চয়তা নেই। কোর্সে স্কিল, গাইডলাইন ও টুলস দেওয়া হয়। আয় নির্ভর করে আপনি কতটা কাজে লাগান তার ওপর।</p></details>
    </div>
  </div>
</section>
</main>

<footer>
  <div class="in">
    <b>Digital Skill</b>
    <a href="https://www.facebook.com/groups/digitalskill27/">ফেইসবুক গ্রুপ</a>
    <a href="{{ route('courses.index') }}">সব কোর্স</a>
    <a href="{{ route('privacy') }}">প্রাইভেসি পলিসি</a>
    <span>© {{ date('Y') }} Paikarinin.com</span>
  </div>
</footer>
<div class="stick off"><a class="btn" href="#join">ফ্রি সেমিনারে রেজিস্ট্রেশন</a></div>
<script>
{
  const $ = s => document.querySelector(s), same = $('#same-number'), phone = $('#phone'), wa = $('#whatsapp');
  const sync = () => { if (same.checked) wa.value = phone.value; wa.readOnly = same.checked; };
  same.addEventListener('change', sync);
  phone.addEventListener('input', sync);
  // The bottom button shows only between the hero's button and the form.
  const seen = new Map(), stick = $('.stick');
  const watch = new IntersectionObserver(es => {
    es.forEach(e => seen.set(e.target, e.isIntersecting));
    stick.classList.toggle('off', [...seen.values()].some(Boolean));
  });
  [$('.say .btn'), $('#join')].forEach(el => watch.observe(el));
  const bad = $('form .error');
  if (bad) bad.parentElement.scrollIntoView({ block: 'center' });
}
</script>
</body>
</html>
