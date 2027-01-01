{{-- Landing page for ads: self-contained styles, so it can go live without a new asset build. --}}
@php
    $bn = fn ($n) => strtr((string) $n, ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']);
    $price = $course->isFree() ? 'ফ্রি' : '৳'.$bn(number_format((float) $course->fee));
    $phone = $settings['site_phone'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Digital Skill: ৯০ দিনের বাংলা কোর্স</title>
<meta name="description" content="৯০ দিনে মাইন্ডসেট, ফেসবুক প্রোফাইল, AI ও অনলাইন ব্যবসা শিখুন বাংলায়। এখনই এনরোল করুন।">
<meta property="og:title" content="৯০ দিনে ডিজিটাল স্কিল শিখুন, সেকেন্ড ইনকাম শুরু করুন">
<meta property="og:description" content="ধাপে ধাপে বাংলা ভিডিও ক্লাস, কাজ, কুইজ ও সার্টিফিকেট।">
<meta property="og:image" content="{{ asset('images/icon-256.png') }}">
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
.pic{margin-inline:-20px;background:var(--sun);display:grid;place-items:end center;padding-top:36px;overflow:hidden}
.phone{width:min(300px,74vw);background:#0d0b26;border-radius:38px 38px 0 0;padding:12px 12px 0;box-shadow:22px 0 0 #e5b800}
.screen{background:#fff;color:var(--ink);border-radius:28px 28px 0 0;padding:20px 16px 26px}
.pic p{margin:0;color:var(--ink);font-size:17px;max-width:none}
.bar{display:flex;justify-content:space-between;align-items:center}.bar span{background:#eef0ff;color:var(--indigo);font-weight:600;font-size:15px;border-radius:8px;padding:2px 10px}
.video{position:relative;margin-top:14px;aspect-ratio:16/10;border-radius:14px;background:var(--indigo);display:grid;place-items:center}.video svg{width:64px}
.video i{position:absolute;inset:auto 14px 12px;height:5px;border-radius:5px;background:linear-gradient(90deg,var(--sun) 62%,#8f89e0 62%)}
.pic .name{margin-top:12px;font-weight:700;font-size:21px}
.pic li{display:flex;align-items:center;gap:10px;padding:9px 0;border-top:1px solid #dddcec;font-size:16px}.pic ul{margin-top:8px}
.pic li::before{content:"";box-sizing:border-box;width:22px;height:22px;flex:none;border-radius:50%;border:2px solid #a5a3c4}
.pic li.ok::before{border:0;background:var(--indigo) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 22 22'%3E%3Cpath d='M6 11.5l3.5 3.5L16 8' fill='none' stroke='%23ffd32a' stroke-width='2.6'/%3E%3C/svg%3E")}
@media(min-width:860px){.split{grid-template-columns:1.05fr 1fr}.say{padding-block:40px 80px}.pic{margin:0 calc(-1*max(20px,(100vw - 1180px)/2 + 20px)) 0 0;align-self:stretch}}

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
.join ol li{counter-increment:n;padding-left:52px;position:relative}
.join ol li::before{content:counter(n,bengali);position:absolute;left:0;top:2px;width:36px;height:36px;border-radius:50%;background:var(--sun);color:var(--ink);font-weight:700;display:grid;place-items:center}
.help{margin-top:26px;color:#dfe2ff}.help a{color:#fff;font-weight:600}
.offer{background:#fff;color:var(--ink);border-radius:16px;padding:28px 24px}
.price{font-size:56px;line-height:1.2;font-weight:700;margin-top:6px}
.offer ul{margin-block:14px 22px}.offer ul li{padding:10px 0;border-top:1px solid #d9d8ea}
.offer .btn{width:100%}.offer .note{margin-top:12px;font-size:16px;color:var(--soft);text-align:center}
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
        <h1>৯০ দিনে ডিজিটাল স্কিল শিখুন, সেকেন্ড ইনকাম শুরু করুন</h1>
        <p>প্রতিদিন ছোট একটি বাংলা ভিডিও ক্লাস আর একটি কাজ। চাকরি, ব্যবসা বা পড়াশোনা ঠিক রেখেই সেকেন্ড ইনকাম করুন।</p>
        <a class="btn" href="{{ route('courses.start-enroll') }}">এখনই এনরোল করুন</a>
        <p class="note">কোর্স ফি {{ $price }}। মেয়াদ {{ $bn($course->durationLabel()) }}।</p>
      </div>
      <div class="pic" aria-hidden="true">
        <div class="phone">
          <div class="screen">
            <p class="bar"><b>আজকের ক্লাস</b><span>দিন ১</span></p>
            <div class="video"><svg viewBox="0 0 64 64"><circle cx="32" cy="32" r="30" fill="#ffd32a"/><path d="M26 20v24l20-12z" fill="#1e1b4b"/></svg><i></i></div>
            <p class="name">মাইন্ডসেট</p>
            <ul><li class="ok">ভিডিও দেখা</li><li class="ok">আজকের কাজ</li><li>কুইজ</li></ul>
          </div>
        </div>
      </div>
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
      <li style="--i:1"><h3>গোলসেট</h3><p>বড় স্বপ্নকে প্রতিদিনের ছোট কাজে ভাগ করা</p></li>
      <li style="--i:2"><h3>ফেইজবুক বেসিক প্রোফাইল টু এডভান্স প্রোফাইল</h3><p>এমনভাবে সাজানো, যাতে মানুষ ভরসা পায়</p></li>
      <li style="--i:3"><h3>নেটওয়ার্কিং</h3><p>সঠিক মানুষের সাথে পরিচয় ও সুসম্পর্ক</p></li>
      <li style="--i:4"><h3>AI</h3><p>ছবি ও ভিডিও বানানো, AI-কে নিজের সহকারী করা</p></li>
      <li style="--i:5"><h3>অনলাইন বিজনেস</h3><p>সঠিক কাস্টমার খুঁজে ঠিকভাবে শুরু করা</p></li>
      <li style="--i:6"><h3>প্যাসিভ ইনকামের ৫টি সিক্রেট ধাপ</h3><p>ধাপে ধাপে গাইডলাইন ও দরকারি টুলস</p></li>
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
      @if($course->certificate_enabled)
      <li><svg viewBox="0 0 56 56" aria-hidden="true"><path d="M18 30l-5 22 15-7 15 7-5-22z" fill="#ffd32a"/><circle cx="28" cy="21" r="18" fill="currentColor"/><circle cx="28" cy="21" r="9" fill="none" stroke="#fff" stroke-width="3"/></svg><h3>সার্টিফিকেট নিন</h3><p>সব ক্লাস শেষ হলে অনলাইন সার্টিফিকেট।</p></li>
      @endif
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
      <h2>তিন ধাপে এনরোল করুন</h2>
      <ol>
        <li><h3>অ্যাকাউন্ট খুলুন</h3>নাম, মোবাইল ও ইমেইল দিয়ে খুলে অ্যাকাউন্ট ভেরিফাই করুন।</li>
        @if($course->isFree())
        <li><h3>ফ্রি ভর্তি হন</h3>কোর্সের পেজে একটি বাটন চাপলেই ভর্তি।</li>
        <li><h3>ক্লাস শুরু করুন</h3>ভর্তির সাথে সাথেই ক্লাস খুলে যাবে।</li>
        @else
        <li><h3>ফি পাঠান</h3>বিকাশ, নগদ বা রকেটে পাঠিয়ে ট্রানজেকশন আইডি (TrxID) দিন।</li>
        <li><h3>ক্লাস শুরু করুন</h3>পেমেন্ট যাচাই হলেই কোর্স চালু হয়ে যাবে।</li>
        @endif
      </ol>
      @if($phone)<p class="help">এনরোল করতে সমস্যা হলে কল করুন: <a href="tel:{{ $phone }}">{{ $phone }}</a></p>@endif
    </div>
    <div class="offer">
      <h3>{{ $course->title }}</h3>
      <p class="price">{{ $price }}</p>
      <ul>
        <li>৯০ দিনের ধাপে ধাপে গাইডলাইন</li>
        <li>বাংলা ভিডিও ক্লাস, কাজ ও কুইজ</li>
        @if($course->days_count > 0 && $course->days_count < 90)<li>এখন {{ $bn($course->days_count) }} দিনের ক্লাস আছে, বাকিগুলো যোগ হচ্ছে</li>@endif
        <li>মেয়াদ {{ $bn($course->durationLabel()) }}</li>
        @if($course->certificate_enabled)<li>কোর্স শেষে অনলাইন সার্টিফিকেট</li>@endif
      </ul>
      <a class="btn" href="{{ route('courses.start-enroll') }}">এখনই এনরোল করুন</a>
      <p class="note">আগে থেকে অ্যাকাউন্ট আছে? <a href="{{ route('courses.start-enroll', ['login' => 1]) }}">লগইন করুন</a></p>
    </div>
  </div>
</section>

<section class="band">
  <div class="in faq">
    <h2>সাধারণ প্রশ্ন</h2>
    <div>
      @unless($course->isFree())
      <details open><summary>ফি কীভাবে দেব?</summary><p>বিকাশ, নগদ বা রকেটে {{ $price }} পাঠাবেন। কোন নাম্বারে পাঠাবেন, তা অ্যাকাউন্ট খোলার পর কোর্সের পেজেই দেখাবে।</p></details>
      <details><summary>টাকা পাঠানোর পর কী হবে?</summary><p>কোর্সের পেজে ট্রানজেকশন আইডি জমা দিলে আমরা পেমেন্ট যাচাই করে কোর্স চালু করে দেব। এরপর "আমার স্কিল" থেকে ক্লাস শুরু করবেন।</p></details>
      @endunless
      @if($course->days_count > 0 && $course->days_count < 90)
      <details><summary>সব ক্লাস কি এখনই পাব?</summary><p>এখন {{ $bn($course->days_count) }} দিনের ক্লাস দেওয়া আছে। বাকি ক্লাসগুলো ধাপে ধাপে যোগ হচ্ছে।</p></details>
      @endif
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
<div class="stick off"><a class="btn" href="{{ route('courses.start-enroll') }}">এনরোল করুন, {{ $price }}</a></div>
<script>
{
  const $ = s => document.querySelector(s);
  // The bottom button shows only between the hero's button and the price card.
  const seen = new Map(), stick = $('.stick');
  const watch = new IntersectionObserver(es => {
    es.forEach(e => seen.set(e.target, e.isIntersecting));
    stick.classList.toggle('off', [...seen.values()].some(Boolean));
  });
  [$('.say .btn'), $('#join')].forEach(el => watch.observe(el));
}
</script>
</body>
</html>
