<?php

/*
 * Deze service maakt het verzendetiket en de retourbon als PDF.
 */

namespace App\Services\Documenten;

use App\Models\Parcel;
use App\Services\Pakketten\ParcelScan;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ParcelDocuments
{
    /**
     * Ik gebruik de scanner-service om de link voor de QR-code op het verzendetiket te maken.
     */
    public function __construct(private ParcelScan $scanner) {}

    /**
     * Het etiket gebruikt de opgeslagen adressen, de datum van vandaag en een QR-code voor de
     * pakketpagina.
     */
    public function label(Parcel $parcel): Response
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(360, 4), new SvgImageBackEnd));
        $qr = base64_encode($writer->writeString($this->scanner->signedUrl($parcel)));
        $details = DB::table('parcel_details')->where('parcel_id', $parcel->id)->first();
        $printDate = now('Europe/Amsterdam')->format('d-m-Y');
        $compact = array_any([
            $parcel->sender_company ?? '', $parcel->sender_name, $parcel->sender_street,
            $parcel->recipient_name, $parcel->recipient_street,
        ], fn (string $text): bool => mb_strlen($text) > 65);
        $pdf = $this->render('drukwerk.etiket', compact('parcel', 'qr', 'details', 'printDate', 'compact'), [0, 0, 283.46, 425.20]);

        return $this->download($pdf, 'etiket-'.$parcel->tracking_code.'.pdf');
    }

    /**
     * De retourbon gaat naar de lokale opslag. Bij een volgende aanvraag geef ik dezelfde PDF terug.
     */
    public function returnSlip(Parcel $parcel): Response
    {
        $path = 'retourbonnen/'.$parcel->tracking_code.'.pdf';
        $pdf = Cache::lock('retourbon:'.$parcel->tracking_code, 20)->block(5, function () use ($parcel, $path): string {
            $disk = Storage::disk('local');
            if ($disk->exists($path)) {
                return $disk->get($path);
            }

            $pdf = $this->render('drukwerk.retourbon', compact('parcel'), 'a4');
            if (! $disk->put($path, $pdf)) {
                throw new RuntimeException('De retourbon kon niet worden opgeslagen.');
            }

            return $pdf;
        });

        return $this->download($pdf, 'retourbon-'.$parcel->tracking_code.'.pdf');
    }

    /**
     * Blade levert de HTML en Dompdf maakt daarvan een PDF op het gekozen papierformaat.
     */
    private function render(string $view, array $data, array|string $paper): string
    {
        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper($paper);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    /**
     * De browser krijgt het PDF-bestand met een herkenbare naam.
     */
    private function download(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
