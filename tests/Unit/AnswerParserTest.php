<?php

namespace Tests\Unit;

use App\Rag\AnswerParser;
use PHPUnit\Framework\TestCase;

class AnswerParserTest extends TestCase
{
    public function test_parses_plain_json(): void
    {
        $a = (new AnswerParser)->parse('{"covered": true, "answer": "Yes", "evidence": [{"excerpt": 1, "page": 3}], "inference": [], "details": {"x": 1}}');

        $this->assertTrue($a['covered']);
        $this->assertSame('Yes', $a['answer']);
        $this->assertSame(3, $a['evidence'][0]['page']);
        $this->assertSame(['x' => 1], $a['details']);
    }

    public function test_strips_markdown_fences_and_surrounding_text(): void
    {
        $parser = new AnswerParser;

        $this->assertSame('A', $parser->parse("```json\n{\"answer\": \"A\"}\n```")['answer']);
        $this->assertSame('B', $parser->parse("Here you go:\n{\"answer\": \"B\"}\nHope that helps")['answer']);
    }

    public function test_keeps_raw_text_when_not_json(): void
    {
        $a = (new AnswerParser)->parse('Sorry, I cannot answer that.');

        $this->assertTrue($a['parse_error']);
        $this->assertSame('Sorry, I cannot answer that.', $a['answer']);
    }
}
