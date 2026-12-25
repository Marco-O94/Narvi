<?php

namespace Narvi\Core\Mails;

use App\Site;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\View;
use Symfony\Component\Mime\Email;

/**
 * What a mail of a module says, as HTML and as text. Both are written from the same list of parts, and nothing in them is read as Markdown or as HTML: a name or a message
 * that a visitor typed stays what it is.
 *
 * A part is "heading", "text", a "link" with its "href", or "rows", each with what stands at its left and at its right.
 */
abstract class PlainLetter extends Mailable
{
    /** @var list<array{heading?: string, text?: string, link?: string, href?: string, rows?: list<array{string, string}>}> */
    private array $parts = [];

    protected string $title = '';

    abstract protected function language(): string;

    /**
     * Who writes, a line each, for the end of the mail.
     *
     * @return list<string>
     */
    abstract protected function signature(): array;

    /**
     * Who reads the answer, and what stands before the title. Null and nothing for the address of the site.
     *
     * @return array{replyTo: Address|null, before: string}
     */
    abstract protected function heads(): array;

    public function envelope(): Envelope
    {
        ['replyTo' => $replyTo, 'before' => $before] = $this->heads();

        return new Envelope(
            from: new Address((string) config('mail.from.address'), Site::current()->name),
            replyTo: $replyTo === null ? [] : [$replyTo],
            subject: $before.$this->title,
            using: [fn (Email $message): Email => $message->text($this->written('letter-text'))],
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->written('letter'));
    }

    private function written(string $view): string
    {
        return View::file(__DIR__."/$view.blade.php", ['language' => $this->language(), 'title' => $this->title, 'parts' => $this->parts, 'seller' => $this->signature()])->render();
    }

    protected function heading(string $heading): static
    {
        $this->parts[] = ['heading' => $heading];

        return $this;
    }

    protected function say(?string $text): static
    {
        if ($text !== null && $text !== '') {
            $this->parts[] = ['text' => $text];
        }

        return $this;
    }

    /**
     * @param  list<array{string, string}>  $rows
     */
    protected function rows(array $rows): static
    {
        $this->parts[] = ['rows' => $rows];

        return $this;
    }

    /**
     * @param  string  $address  of this site when it begins with a "/"
     */
    protected function link(string $link, string $address): static
    {
        $this->parts[] = ['link' => $link, 'href' => str_starts_with($address, '/') ? Site::url($address) : $address];

        return $this;
    }
}
