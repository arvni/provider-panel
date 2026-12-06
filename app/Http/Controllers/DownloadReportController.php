<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\ApiServiceException;
use App\Models\Order;
use App\Services\ApiService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DownloadReportController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * When the lab has no file to hand over (an order whose tests are all
     * reportless, say) or can't be reached, the user is sent back to the
     * order with a message instead of an error page.
     *
     * @throws AuthorizationException
     */
    public function __invoke(Order $order, Request $request): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('report', $order);
        $filename = "$order->orderId.zip";
        $path = "Users/$order->user_id/Orders/$filename";
        $url = config('api.server_url').config('api.report_path')."$order->server_id/report";

        try {
            $report = ApiService::get($url);
        } catch (ApiServiceException $e) {
            return redirect()->route('orders.show', $order)->with([
                'status' => $this->labStatus($e) === 404
                    ? 'The lab has no report file for this order. Please contact the lab if you expected one.'
                    : 'The report could not be fetched from the lab. Please try again shortly.',
                'error' => true,
            ]);
        }

        if (Storage::exists($path)) {
            Storage::delete($path);
        }
        Storage::disk('local')->put($path, $report);
        $order->status = OrderStatus::REPORT_DOWNLOADED;
        $order->save();

        return Response::download(storage_path('app/'.$path), $filename);
    }

    /**
     * The HTTP status the lab answered with, when it answered at all.
     */
    private function labStatus(ApiServiceException $e): ?int
    {
        $previous = $e->getPrevious();

        if ($previous instanceof RequestException) {
            return $previous->response->status();
        }

        return $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : null;
    }
}
