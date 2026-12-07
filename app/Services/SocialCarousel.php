<?php

namespace App\Services;

use App\Models\SocialPost;
use App\Services\Bookkeeping\Pdf;
use Illuminate\Validation\Rule;

/** Draws a post's slides as a square, branded PDF, which LinkedIn shows as a swipeable carousel. */
class SocialCarousel
{
    public const LAYOUTS = ['cover', 'stat', 'list', 'steps', 'compare', 'closing'];

    /** Width and height of a slide in points. */
    private const SIZE = 540;

    public function __construct(private Pdf $pdf) {}

    /**
     * Every field at its limit still fits its slide: change them together with the sizes in social/pdf.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'slides' => ['array', 'min:1', 'max:10'],
            'slides.*.layout' => ['required', Rule::in(self::LAYOUTS)],
            'slides.*.title' => ['required', 'string', 'max:70'],
            'slides.*.kicker' => ['nullable', 'string', 'max:40'],
            'slides.*.text' => ['nullable', 'prohibited_if:slides.*.layout,list,steps,compare', 'string', 'max:140'],
            'slides.*.value' => ['nullable', 'required_if:slides.*.layout,stat', 'string', 'max:7'],
            'slides.*.items' => ['nullable', 'required_if:slides.*.layout,list,steps', 'array', 'max:4'],
            'slides.*.items.*' => ['string', 'max:70'],
            'slides.*.left' => ['nullable', 'required_if:slides.*.layout,compare', 'array'],
            'slides.*.right' => ['nullable', 'required_if:slides.*.layout,compare', 'array'],
            'slides.*.left.heading' => ['required_with:slides.*.left', 'string', 'max:24'],
            'slides.*.right.heading' => ['required_with:slides.*.right', 'string', 'max:24'],
            'slides.*.left.items' => ['required_with:slides.*.left', 'array', 'max:3'],
            'slides.*.right.items' => ['required_with:slides.*.right', 'array', 'max:3'],
            'slides.*.left.items.*' => ['string', 'max:40'],
            'slides.*.right.items.*' => ['string', 'max:40'],
        ];
    }

    public function render(SocialPost $post): string
    {
        return $this->pdf->render('social.pdf', ['post' => $post, 'style' => $post->style()], Pdf::brandFontOptions(), [0, 0, self::SIZE, self::SIZE])->output();
    }
}
