<?php

namespace Tests\Unit;

use App\Support\MinuteText;
use Tests\TestCase;

class MinuteTextTest extends TestCase
{
    public function test_what_a_line_is_about_is_bold_and_nothing_else_is_html(): void
    {
        $this->assertSame("<b>Decision:</b> Visits begin<br />\n&lt;script&gt; The Decision: stays", MinuteText::html("Decision: Visits begin\n<script> The Decision: stays"));
        $this->assertSame('<b>Azimio:</b> Tuanze', MinuteText::html('Azimio: Tuanze'));
        $this->assertSame('', MinuteText::html(null));
    }
}
