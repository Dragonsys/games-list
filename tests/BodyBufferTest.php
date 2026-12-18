<?php

declare(strict_types=1);

use GamesList\Net\BodyBuffer;

final class BodyBufferTest extends TestCase
{
    public function testItTakesBytesUpToTheLimit(): void
    {
        $buffer = new BodyBuffer(10);
        $this->assertSame(6, $buffer->append('abcdef'), 'first chunk');
        $this->assertSame(4, $buffer->append('ghij'), 'a chunk that reaches the limit exactly');
        $this->assertSame('abcdefghij', $buffer->contents(), 'contents');
        $this->assertTrue(!$buffer->exceeded(), 'not exceeded at the limit');
    }

    public function testItRefusesTheChunkThatPassesTheLimit(): void
    {
        $buffer = new BodyBuffer(10);
        $buffer->append('abcdef');
        $this->assertSame(0, $buffer->append('ghijk'), 'zero tells curl to stop');
        $this->assertTrue($buffer->exceeded(), 'exceeded');
        $this->assertSame('abcdef', $buffer->contents(), 'nothing past the limit is kept');
    }
}
