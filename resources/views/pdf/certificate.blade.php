<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate {{ $certificate->number }} | {{ $academy }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; margin: 0; }
        .frame { margin: 28px; padding: 38px 48px; height: 640px; border: 6px solid {{ $color }}; text-align: center; }
        .academy { font-size: 16px; letter-spacing: 4px; text-transform: uppercase; color: {{ $color }}; }
        h1 { font-size: 34px; margin: 26px 0 6px; color: {{ $color }}; }
        .lead { font-size: 13px; color: #4b5563; margin: 22px 0 8px; }
        .holder { font-size: 32px; font-weight: bold; margin: 6px 0; }
        .programme { font-size: 22px; margin: 6px 0; }
        .level { font-size: 13px; color: #4b5563; }
        .details { margin-top: 60px; font-size: 12px; color: #4b5563; line-height: 1.8; }
        .number { font-weight: bold; color: #111827; }
    </style>
</head>
<body>
    <div class="frame">
        <div class="academy">{{ $academy }}</div>
        <h1>Certificate of Completion</h1>
        <div class="lead">This is to certify that</div>
        <div class="holder">{{ $certificate->holder_name }}</div>
        <div class="lead">has successfully completed</div>
        <div class="programme">{{ $certificate->programme?->name }}</div>
        <div class="level">Level: {{ $certificate->level }}</div>
        <div class="details">
            Issued on {{ $issuedOn }}<br>
            Certificate number: <span class="number">{{ $certificate->number }}</span>
            @if ($verifyUrl)
                <br>Verify at {{ $verifyUrl }}
            @endif
        </div>
    </div>
</body>
</html>
