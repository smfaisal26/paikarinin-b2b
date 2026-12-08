{{-- Animated "BETA" tag beside the site logo (styles inline: no CSS rebuild needed). --}}
<span class="beta-badge" title="সাইটটি এখন বেটা সংস্করণে">BETA</span>
<style>
    .beta-badge { position: relative; display: inline-flex; align-items: center; flex-shrink: 0; overflow: hidden;
        padding: .18rem .55rem; border-radius: 999px; font-size: .7rem; font-weight: 700; letter-spacing: .12em; line-height: 1.2; color: #fff;
        background: linear-gradient(90deg, #f97316, #ec4899, #8b5cf6, #f97316); background-size: 300% 100%;
        box-shadow: 0 0 0 0 rgba(236, 72, 153, .55); animation: beta-flow 3s linear infinite, beta-pulse 2s ease-out infinite; }
    .beta-badge::after { content: ""; position: absolute; top: 0; left: -60%; width: 40%; height: 100%; transform: skewX(-20deg);
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .75), transparent); animation: beta-shine 2.4s ease-in-out infinite; }
    @keyframes beta-flow { to { background-position: 300% 0; } }
    @keyframes beta-pulse { 0% { box-shadow: 0 0 0 0 rgba(236, 72, 153, .55); } 70% { box-shadow: 0 0 0 8px rgba(236, 72, 153, 0); } 100% { box-shadow: 0 0 0 0 rgba(236, 72, 153, 0); } }
    @keyframes beta-shine { 0% { left: -60%; } 60%, 100% { left: 130%; } }
    @media (prefers-reduced-motion: reduce) { .beta-badge, .beta-badge::after { animation: none; } }
</style>
