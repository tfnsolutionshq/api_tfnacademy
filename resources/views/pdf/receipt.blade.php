<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt {{ $payment->reference }} | TFN Academy</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            line-height: 1.5;
            color: #1f2937;
            margin: 28px 32px;
        }
        .header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .brand {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #475569;
            margin-bottom: 4px;
        }
        h1 {
            font-size: 20px;
            color: #0f172a;
            margin: 0 0 6px 0;
        }
        .status-badge {
            display: inline-block;
            font-size: 10px;
            font-weight: bold;
            padding: 2px 8px;
            background: #dcfce7;
            color: #166534;
            border-radius: 3px;
            text-transform: uppercase;
        }
        .section {
            margin-bottom: 18px;
        }
        .section-title {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
            margin: 0 0 8px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td, th {
            padding: 6px 8px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        th {
            color: #475569;
            font-weight: bold;
            width: 34%;
        }
        .amount-col {
            text-align: right;
        }
        .total-row td, .total-row th {
            border-top: 2px solid #0f172a;
            border-bottom: none;
            font-weight: bold;
            font-size: 12px;
            color: #0f172a;
        }
        .footer {
            margin-top: 28px;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            font-size: 9px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">TFN Academy &bull; TurboFlux Network Solutions Ltd</div>
        <h1>Official Payment Receipt</h1>
        <div>
            <strong>Receipt Reference:</strong> {{ $payment->reference }}
            &nbsp;|&nbsp;
            <strong>Date:</strong> {{ $paidAtFormatted }}
            &nbsp;|&nbsp;
            <span class="status-badge">{{ strtoupper($payment->status->value) }}</span>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Applicant &amp; Programme Details</div>
        <table>
            <tr>
                <th>Application Reference</th>
                <td>{{ $application->reference }}</td>
            </tr>
            <tr>
                <th>Applicant Name</th>
                <td>{{ $application->name }}</td>
            </tr>
            <tr>
                <th>Email Address</th>
                <td>{{ $application->email }}</td>
            </tr>
            <tr>
                <th>Phone Number</th>
                <td>{{ $application->phone }}</td>
            </tr>
            <tr>
                <th>Programme</th>
                <td>{{ $application->programme?->name ?? 'TFN Academy Programme' }}</td>
            </tr>
            <tr>
                <th>Starting Point</th>
                <td>{{ $application->starting_point->value }}</td>
            </tr>
            <tr>
                <th>Training Location</th>
                <td>{{ $trainingLocation }}</td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Payment Breakdown</div>
        <table>
            <tr>
                <th>Payment Method</th>
                <td>@switch($payment->method->value)
                    @case('transfer') Bank Transfer @break
                    @case('cash') Cash @break
                    @case('scholarship_full') Scholarship (full) @break
                    @default Online Gateway
                @endswitch</td>
            </tr>
            <tr>
                <th>Payment Status</th>
                <td>{{ ucfirst($payment->status->value) }}</td>
            </tr>
            <tr>
                <th>Course Fee</th>
                <td class="amount-col">{{ $feeFormatted }}</td>
            </tr>
            <tr>
                <th>Discount</th>
                <td class="amount-col">- {{ $discountFormatted }}</td>
            </tr>
            <tr class="total-row">
                <th>Amount Paid</th>
                <td class="amount-col">{{ $amountPaidFormatted }}</td>
            </tr>
        </table>
    </div>

    <div class="footer">
        TFN Academy &bull; {{ $trainingLocation }} &bull; Generated {{ $generatedAt }}
    </div>
</body>
</html>
