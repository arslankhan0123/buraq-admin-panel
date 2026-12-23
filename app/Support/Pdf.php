<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The one place every PDF of the panel is made, so they all share the same look:
 * one branded header (logo + company details + document title) at the top of the first page, then the content cards,
 * with a running footer and page numbers.
 *
 * Needs the dompdf library:  composer require dompdf/dompdf
 */
class Pdf
{
    public static function available(): bool
    {
        return class_exists(\Dompdf\Dompdf::class);
    }

    /**
     * @param  string  $title  big title on the cover and in the header
     * @param  string|null  $subtitle  line under the title
     * @param  array<string, string>  $meta  "Label => value" rows of the information card under the header
     * @param  string  $view  Blade view with the pages after the cover
     * @param  array<string, mixed>  $data  data for that view
     */
    public static function download(string $title, ?string $subtitle, array $meta, string $view, array $data, string $orientation = 'portrait'): Response
    {
        abort_unless(self::available(), 503, 'PDF export needs the dompdf library. Run: composer require dompdf/dompdf');

        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $company = CompanyProfile::details();
        $html = view('pdf.document', [
            'title' => $title,
            'subtitle' => $subtitle,
            'meta' => ['Date generated' => now()->format('M d, Y, h:i A')] + $meta,
            'metaTitle' => $data['metaTitle'] ?? 'Report information',
            'company' => $company,
            'logo' => CompanyProfile::logoDataUri(),
            'content' => view($view, $data)->render(),
        ])->render();

        $options = new \Dompdf\Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('chroot', [base_path(), storage_path()]);

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        self::decorate($dompdf, $company, $title);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($title) ?: 'document').'-'.now()->format('Ymd-His').'.pdf"',
        ]);
    }

    /**
     * An image of the default disk as a small data URI for embedding (scaled down to keep PDFs light).
     * Returns null when the file is missing or isn't a usable image.
     */
    public static function imageSrc(string $path, int $max = 700): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk();
        if (! $disk->exists($path)) {
            return null;
        }
        $raw = $disk->get($path);

        if (function_exists('imagecreatefromstring') && ($img = @imagecreatefromstring($raw))) {
            $w = imagesx($img);
            $h = imagesy($img);
            $scale = min(1, $max / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $out = imagecreatetruecolor($nw, $nh);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            ob_start();
            imagejpeg($out, null, 78);
            $jpeg = ob_get_clean();

            return 'data:image/jpeg;base64,'.base64_encode($jpeg);
        }

        return strlen($raw) < 1500000 ? 'data:'.$disk->mimeType($path).';base64,'.base64_encode($raw) : null;
    }

    /** Running header and footer on every page except the cover. */
    protected static function decorate(\Dompdf\Dompdf $dompdf, array $company, string $title): void
    {
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $bold = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'bold');
        $w = $canvas->get_width();
        $h = $canvas->get_height();
        $name = (string) ($company['name'] ?? '');
        $contact = '';
        $title = Str::limit($title, 70);

        $canvas->page_script(function ($page, $count, $canvas, $metrics) use ($font, $bold, $w, $h, $name, $contact, $title) {
            $blue = [0.04, 0.44, 0.64];
            $grey = [0.55, 0.62, 0.70];
            // slim running header on the pages after the first (the first has the full header)
            if ($page > 1) {
                $canvas->text(32, 22, $name, $bold, 8.5, $blue);
                $tw = $metrics->getTextWidth($title, $font, 8);
                $canvas->text($w - 32 - $tw, 22.5, $title, $font, 8, $grey);
                $canvas->line(32, 32, $w - 32, 32, [0.74, 0.86, 0.94], 1);
            }
            // footer on every page
            $canvas->line(32, $h - 38, $w - 32, $h - 38, [0.86, 0.9, 0.94], 0.8);
            $note = $name.'  •  Confidential  •  Generated automatically';
            $nw = $metrics->getTextWidth($note, $font, 7.5);
            $canvas->text(($w - $nw) / 2, $h - 27, $note, $font, 7.5, $grey);
            $label = 'Page '.$page.' of '.$count;
            $lw = $metrics->getTextWidth($label, $font, 7);
            $canvas->text($w - 32 - $lw, $h - 27, $label, $font, 7, $grey);
        });
    }
}
