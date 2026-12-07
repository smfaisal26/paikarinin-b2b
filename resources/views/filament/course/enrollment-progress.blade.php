@if($enrollment)
    <div class="space-y-3 text-sm">
        <p><strong>{{ $summary['percent'] }}%</strong> সম্পন্ন: {{ $summary['done'] }}/{{ $summary['total'] }} ভিডিও
            @if($enrollment->completed_at) · ✅ কোর্স শেষ {{ $enrollment->completed_at->format('d M Y') }} @endif
            @if($enrollment->certificate_code) · 🏅 <a href="{{ route('certificates.show', $enrollment->certificate_code) }}" target="_blank" style="text-decoration: underline">{{ $enrollment->certificate_code }}</a> @endif
        </p>
        <table style="width: 100%; border-collapse: collapse">
            <thead>
                <tr style="text-align: left; border-bottom: 1px solid #e5e7eb">
                    <th style="padding: 6px">দিন</th><th style="padding: 6px">শিরোনাম</th><th style="padding: 6px">ভিডিও</th><th style="padding: 6px">কুইজ</th><th style="padding: 6px">অবস্থা</th>
                </tr>
            </thead>
            <tbody>
                @foreach($states as $s)
                    <tr style="border-bottom: 1px solid #f3f4f6">
                        <td style="padding: 6px; font-weight: 600">{{ $s['day']->label() }}</td>
                        <td style="padding: 6px">{{ $s['day']->title }}</td>
                        <td style="padding: 6px">{{ $s['lessons_done'] }}/{{ $s['lessons_total'] }}</td>
                        <td style="padding: 6px">{{ $s['has_quiz'] ? ($s['quiz_passed'] ? 'পাস' : 'বাকি') : '—' }}</td>
                        <td style="padding: 6px">{{ $s['complete'] ? '✅ সম্পন্ন' : ($s['unlocked'] ? '▶ চালু' : '🔒 লক') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
