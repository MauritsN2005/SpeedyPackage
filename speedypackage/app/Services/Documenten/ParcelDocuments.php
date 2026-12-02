<?php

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
    public function __construct(private ParcelScan $scanner) {}

    public function label(Parcel $parcel): Response
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(360, 4), new SvgImageBackEnd));
        $qr = base64_encode($writer->writeString($this->scanner->signedUrl($parcel)));
        $details = DB::table('parcel_details')->where('parcel_id', $parcel->id)->first();
        $pdf = $this->render('drukwerk.etiket', compact('parcel', 'qr', 'details'), [0, 0, 283.46, 425.20]);

        return $this->download($pdf, 'etiket-'.$parcel->tracking_code.'.pdf');
    }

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

    private function download(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
