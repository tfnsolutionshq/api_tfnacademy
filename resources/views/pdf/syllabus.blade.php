<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $programme->name }} — Syllabus | TFN Academy</title>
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
        .tagline {
            font-size: 12px;
            color: #334155;
            margin: 0 0 8px 0;
        }
        .meta {
            font-size: 10px;
            color: #475569;
        }
        .section {
            margin-bottom: 16px;
        }
        .section-title {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
            margin: 14px 0 8px 0;
        }
        .level-box {
            margin-bottom: 14px;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
        }
        .level-title {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 6px 0;
        }
        .kv-label {
            font-weight: bold;
            color: #0f172a;
        }
        ul, ol {
            margin: 4px 0 8px 18px;
            padding: 0;
        }
        li {
            margin-bottom: 4px;
        }
        .badge {
            display: inline-block;
            font-size: 9px;
            font-weight: bold;
            padding: 1px 5px;
            background: #e2e8f0;
            color: #0f172a;
            border-radius: 3px;
            margin-left: 4px;
        }
        .footer {
            margin-top: 24px;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            font-size: 9px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">TFN Academy &bull; Awka, Nigeria</div>
        <h1>{{ $programme->name }}</h1>
        <p class="tagline">{{ $programme->tagline }}</p>
        <div class="meta">
            <strong>Category:</strong> {{ $programme->category?->name ?? 'General' }}
            @if(! empty($programme->tags))
                &nbsp;|&nbsp; <strong>Focus:</strong> {{ implode(', ', $programme->tags) }}
            @endif
            &nbsp;|&nbsp; <strong>Standard Fee:</strong> {{ $formattedFee }}
        </div>
    </div>

    <div class="section">
        <div class="section-title">Programme Overview</div>
        <p><span class="kv-label">What you need to know:</span> {{ $programme->need_to_know }}</p>
        <p><span class="kv-label">What you will be able to do:</span> {{ $programme->able_to_do }}</p>
        <p><span class="kv-label">Real-world problem solved:</span> {{ $programme->real_world_problem }}</p>
        <p><span class="kv-label">Proof project:</span> {{ $programme->proof_project }}</p>
        <p><span class="kv-label">Career translation:</span> {{ $programme->career_translation }}</p>
        <p><span class="kv-label">Tools &amp; setup:</span> {{ $programme->tools_text }}</p>
    </div>

    @if($programme->certifications->isNotEmpty())
        <div class="section">
            <div class="section-title">Target Industry Certifications</div>
            <ul>
                @foreach($programme->certifications as $certification)
                    <li>{{ $certification->name }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="section">
        <div class="section-title">Curriculum &amp; Levels</div>
        @foreach($programme->levels as $level)
            <div class="level-box">
                <div class="level-title">{{ $level->kind->value }}</div>
                <p><span class="kv-label">Prerequisites:</span> {{ $level->prerequisites }}</p>
                <p><span class="kv-label">Expectations:</span> {{ $level->expectations }}</p>

                @if($level->modules->isNotEmpty())
                    <p class="kv-label">Modules:</p>
                    <ol>
                        @foreach($level->modules as $module)
                            <li>
                                <strong>{{ $module->name }}</strong>
                                @if($module->is_capstone)
                                    <span class="badge">Capstone</span>
                                @endif
                                @if($module->is_certification_prep)
                                    <span class="badge">Certification Prep</span>
                                @endif
                                <br>
                                <span>{{ $module->description }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if($level->projects->isNotEmpty())
                    <p class="kv-label">Hands-on Projects:</p>
                    <ul>
                        @foreach($level->projects as $project)
                            <li>
                                <strong>{{ $project->label }}:</strong> {{ $project->description }}
                                @if($project->is_capstone)
                                    <span class="badge">Capstone</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>

    <div class="footer">
        TFN Academy &bull; Syllabus generated from official programme curriculum &bull; {{ $generatedAt }}
    </div>
</body>
</html>
