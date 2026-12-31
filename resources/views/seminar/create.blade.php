<x-app-layout title="ফ্রি অনলাইন সেমিনার" description="Digital Skill-এর ফ্রি অনলাইন সেমিনারে যোগ দিতে রেজিস্ট্রেশন করুন।">
    <div class="mx-auto max-w-md">
        <section class="ds-hero mb-5">
            <span class="ds-pill">Google Meet · সম্পূর্ণ ফ্রি</span>
            <h1 class="mt-3">ফ্রি অনলাইন সেমিনার</h1>
            <p class="mt-1">নিচের ফর্মটি পূরণ করে আপনার সিট নিশ্চিত করুন।</p>
        </section>

        <form method="POST" action="{{ route('seminar.store') }}" class="card p-6">
            @csrf
            <x-field name="name" label="নাম *" required maxlength="100" autocomplete="name" />
            <x-field name="phone" label="মোবাইল নাম্বার *" type="tel" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX" />
            <x-field name="whatsapp" label="WhatsApp নাম্বার *" type="tel" required maxlength="20" inputmode="tel" placeholder="01XXXXXXXXX" />
            <label class="mb-4 flex items-center gap-2 text-sm"><input type="checkbox" id="same-number"> মোবাইল নাম্বারটিই আমার WhatsApp নাম্বার</label>
            <x-field name="address" label="ঠিকানা *" required maxlength="255" autocomplete="street-address" placeholder="এলাকা, জেলা" />
            <x-field name="occupation" label="পেশা *" required maxlength="100" placeholder="যেমন: ছাত্র, চাকরি, ব্যবসা, গৃহিণী" />
            <div style="position:absolute;left:-9999px" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
            <button class="btn-primary w-full">রেজিস্ট্রেশন করুন</button>
            <p class="mt-3 text-center text-sm text-gray-500">সেমিনারের তথ্য জানাতে এই নাম্বারে যোগাযোগ করা হবে।</p>
        </form>
    </div>
    @push('scripts')
    <script>
        (() => {
            const same = document.getElementById('same-number');
            const phone = document.getElementById('phone');
            const whatsapp = document.getElementById('whatsapp');
            const sync = () => {
                if (same.checked) { whatsapp.value = phone.value; }
                whatsapp.readOnly = same.checked;
            };
            same.addEventListener('change', sync);
            phone.addEventListener('input', sync);
        })();
    </script>
    @endpush
</x-app-layout>
