<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 1.5cm 1cm 1cm; }
        body { margin: 0; font-family: 'Times New Roman', serif; font-size: 12pt; line-height: 1.2; color: #000; orphans: 1; widows: 1; }
        h1, p { margin: 0 0 2pt; font-size: 12pt; line-height: 1.2; }
        h1, .subtitle { text-align: center; }
        .prompt, .option { white-space: pre-wrap; overflow-wrap: break-word; }
        .answer-page { page-break-before: always; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .choices td { vertical-align: top; padding: 0 8pt 0 0; }
        .answer-key td { width: 20%; padding: 3pt 5pt; border: 0.75pt solid #a8b2ab; }
    </style>
</head>
<body>
@if ($showQuestions)
    <h1>{{ $title }}</h1>
    <p class="subtitle">{{ $subtitle }}</p>
    <p>Họ và tên: ..............................................................................................</p>
    @foreach ($questions as $question)
        <div class="question">
            <p class="prompt"><strong>Câu {{ $question['position'] }}. {{ $question['prompt'] }}</strong></p>
            @if (count($question['rows'][0]) === 1)
                @foreach ($question['rows'] as [$choice])
                    <p class="option">{{ $choice }}</p>
                @endforeach
            @else
                <table class="choices" role="presentation">
                    @foreach ($question['rows'] as $choices)
                        <tr>
                            @foreach ($choices as $choice)
                                <td><p class="option">{{ $choice }}</p></td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    @endforeach
@endif
@if ($showAnswers)
    <section @class(['answer-page' => $showQuestions])>
        <h1>Bảng đáp án</h1>
        <p class="subtitle">{{ $title }}</p>
        @if (! empty($correctionDate))
            <p class="subtitle">Đính chính gần nhất: {{ $correctionDate }}</p>
        @endif
        <table class="answer-key" aria-label="Bảng đáp án">
            @foreach (array_chunk($answerKey, 5, true) as $entries)
                <tr>
                    @foreach ($entries as $position => $letter)
                        <td><p>{{ $position }}. {{ $letter ?? 'Chưa có đáp án' }}</p></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </section>
@endif
</body>
</html>
