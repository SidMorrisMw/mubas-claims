<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\URL;

/**
 * The public claim verification link and its QR code. The link is a signed
 * route with no expiry, built from the claim reference, so a guessable
 * reference alone verifies nothing. Nothing is stored for it.
 */
class ClaimVerification
{
    /** Plain-words status shown on the verification page. */
    public static function statusWords(ClaimStatus $status): string
    {
        return match ($status) {
            ClaimStatus::Draft => 'Draft',
            ClaimStatus::Submitted => 'Submitted, with the Head of Department',
            ClaimStatus::HodApproved => 'Approved by the Head of Department, with the Dean',
            ClaimStatus::DeanApproved => 'Approved for payment, with Finance',
            ClaimStatus::Paid => 'Paid',
            ClaimStatus::Rejected => 'Rejected',
        };
    }

    /**
     * The big badge on the page: a short label and a colour per state.
     *
     * @return array{label: string, tone: string}
     */
    public static function badge(ClaimStatus $status): array
    {
        return match ($status) {
            ClaimStatus::Submitted => ['label' => 'With HOD', 'tone' => 'blue'],
            ClaimStatus::HodApproved => ['label' => 'With Dean', 'tone' => 'indigo'],
            ClaimStatus::DeanApproved => ['label' => 'Approved for payment', 'tone' => 'teal'],
            ClaimStatus::Paid => ['label' => 'Paid', 'tone' => 'green'],
            ClaimStatus::Rejected => ['label' => 'Rejected', 'tone' => 'amber'],
            ClaimStatus::Draft => ['label' => 'Draft', 'tone' => 'grey'],
        };
    }

    /**
     * The progress tracker: each stage and whether the claim has reached
     * it. Stage names only; no names, amounts or dates.
     *
     * @return array<int, array{label: string, reached: bool}>
     */
    public static function stages(ClaimStatus $status): array
    {
        $reached = match ($status) {
            ClaimStatus::Submitted, ClaimStatus::Rejected => 1,
            ClaimStatus::HodApproved => 2,
            ClaimStatus::DeanApproved => 3,
            ClaimStatus::Paid => 5,
            ClaimStatus::Draft => 0,
        };

        return collect(['Submitted', 'HOD', 'Dean', 'Finance', 'Paid'])
            ->map(fn (string $label, int $i) => ['label' => $label, 'reached' => $i < $reached])
            ->all();
    }

    /** The MUBAS crest as a data URI from the local asset, or null if the file is missing. */
    public function crestDataUri(): ?string
    {
        $path = public_path('images/MUBAS new logo.png');

        return file_exists($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : null;
    }

    public function url(Claim $claim): string
    {
        return URL::signedRoute('claims.verify', ['reference' => $claim->reference]);
    }

    /**
     * A PNG data URI of the QR for the claim's verification link, drawn
     * with GD from the encoder's matrix (pure PHP encoder, no imagick, no
     * web service). Null for a draft, which does not verify.
     */
    public function qrDataUri(Claim $claim): ?string
    {
        if ($claim->status === ClaimStatus::Draft || ! $claim->reference) {
            return null;
        }

        return $this->pngDataUri($this->url($claim));
    }

    public function pngDataUri(string $content, int $cell = 6, int $quiet = 4): string
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $size = $matrix->getWidth();
        $pixels = ($size + 2 * $quiet) * $cell;

        $image = imagecreate($pixels, $pixels);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $pixels, $pixels, $white);

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = ($x + $quiet) * $cell;
                    $py = ($y + $quiet) * $cell;
                    imagefilledrectangle($image, $px, $py, $px + $cell - 1, $py + $cell - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
