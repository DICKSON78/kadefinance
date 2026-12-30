<!DOCTYPE html>
<html>
<head><meta name="color-scheme" content="only light">
    <meta charset="UTF-8"><base target="_blank"><title>{{ $message->subject ?: 'Message' }}</title>
    <style>body{font-family:Poppins,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1a2233;margin:0;padding:2px;overflow-wrap:anywhere}img{max-width:100%;height:auto}a{color:#2F5D5B}blockquote{margin-left:8px;padding-left:12px;border-left:2px solid #C3C9DA}pre{white-space:pre-wrap}table{max-width:100%}.top{border-bottom:1px solid #C3C9DA;margin-bottom:16px;padding-bottom:12px;font-size:13px}.top h1{font-size:18px;margin:0 0 8px}</style>
</head>
<body>
@if($isPrint)
    <div class="top"><h1>{{ $message->subject ?: 'No subject' }}</h1><div>From: {{ $message->isIncoming() ? trim($message->from_name.' <'.$message->from_email.'>') : $message->institution?->name }}</div><div>To: {{ implode(', ', $message->people['to'] ?? [$message->recipient]) }}</div>@if($message->people['cc'] ?? null)<div>Cc: {{ implode(', ', $message->people['cc']) }}</div>@endif<div>{{ $message->sent_at?->format('D, d M Y, H:i') }}</div></div>
@endif
@if($message->html !== null){!! $hasFar ? $message->html : preg_replace('/(<img\b[^>]*?)\ssrc\s*=\s*(["\']?)https?:[^>"\'\s]*\2/i', '$1', $message->html) !!}@else<div style="white-space:pre-line">{{ $message->content }}</div>@endif
</body>
</html>
