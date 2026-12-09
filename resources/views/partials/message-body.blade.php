@php
    // Render an already-masked message body with each redaction token wrapped in
    // its own inline element so it is individually addressable and styleable.
    //
    // XSS safety: the full body is HTML-escaped FIRST via e(), neutralizing any
    // markup in user content. Only AFTER escaping do we substitute the two fixed
    // server-generated literal tokens (from ContactMaskingService) with our own
    // static <span> markup. We never inject user input, so the {!! !!} echo below
    // is safe. The literal token text is preserved verbatim inside each span.
    $rendered = e($body);
    $rendered = str_replace(
        '[redacted-email]',
        '<span class="vc-redacted" data-redaction="email">[redacted-email]</span>',
        $rendered,
    );
    $rendered = str_replace(
        '[redacted-phone]',
        '<span class="vc-redacted" data-redaction="phone">[redacted-phone]</span>',
        $rendered,
    );
@endphp
{!! $rendered !!}
