<?php

namespace Modules\Shared\Services;

use App\Support\LogSanitizer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ObservableInventoryGrpcService extends InventoryGrpcService
{
    public function __construct(
        private readonly InventoryGrpcService $inner
    ) {}

    public function listProducts(array $metadata = [])
    {
        return $this->traceCall('listProducts', [], fn (array $meta) => $this->inner->listProducts($meta), $metadata);
    }

    public function createProduct(array $data, array $metadata = [])
    {
        return $this->traceCall('createProduct', $data, fn (array $meta) => $this->inner->createProduct($data, $meta), $metadata);
    }

    public function updateStock(string $uuid, int $delta, array $metadata = [])
    {
        return $this->traceCall('updateStock', [
            'product_id' => $uuid,
            'delta'      => $delta,
        ], fn (array $meta) => $this->inner->updateStock($uuid, $delta, $meta), $metadata);
    }

    public function deleteProduct(string $productId, array $metadata = [])
    {
        return $this->traceCall('deleteProduct', [
            'product_id' => $productId,
        ], fn (array $meta) => $this->inner->deleteProduct($productId, $meta), $metadata);
    }

    public function reserveStock(string $productId, int $quantity, array $metadata = [])
    {
        return $this->traceCall('reserveStock', [
            'product_id' => $productId,
            'quantity'   => $quantity,
        ], fn (array $meta) => $this->inner->reserveStock($productId, $quantity, $meta), $metadata);
    }

    public function releaseStock(string $productId, int $quantity, array $metadata = [])
    {
        return $this->traceCall('releaseStock', [
            'product_id' => $productId,
            'quantity'   => $quantity,
        ], fn (array $meta) => $this->inner->releaseStock($productId, $quantity, $meta), $metadata);
    }

    public function checkStock(string $productId, int $quantity, array $metadata = []): bool
    {
        return (bool) $this->traceCall('checkStock', [
            'product_id' => $productId,
            'quantity'   => $quantity,
        ], fn (array $meta) => $this->inner->checkStock($productId, $quantity, $meta), $metadata);
    }

    private function traceCall(string $method, array $contextData, callable $callback, array $extraMetadata = []): mixed
    {
        $start = microtime(true);
        $correlationId = (string) (
            request()->attributes->get('correlation_id')
            ?? request()->header('X-Correlation-ID')
            ?? (string) Str::uuid()
        );
        $instance = env('APP_INSTANCE', gethostname() ?: 'unknown');

        $metadata = array_merge($extraMetadata, [
            'correlation_id' => [$correlationId],
        ]);

        Log::withContext([
            'correlation_id' => $correlationId,
            'instance'       => $instance,
        ]);

        Log::info("grpc.client.{$method}.started", array_merge([
            'correlation_id' => $correlationId,
            'instance'       => $instance,
            'grpc_method'    => $method,
        ], LogSanitizer::sanitize($contextData)));

        try {
            $result = $callback($metadata);

            Log::info("grpc.client.{$method}.succeeded", [
                'correlation_id' => $correlationId,
                'instance'       => $instance,
                'grpc_method'    => $method,
                'duration_ms'    => round((microtime(true) - $start) * 1000, 2),
            ]);

            return $result;
        } catch (\Throwable $e) {
            Log::error("grpc.client.{$method}.failed", [
                'correlation_id' => $correlationId,
                'instance'       => $instance,
                'grpc_method'    => $method,
                'duration_ms'    => round((microtime(true) - $start) * 1000, 2),
                'error_code'     => $e->getCode(),
                'error'          => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}