<?php

namespace Modules\Shared\Services;

use Exception;
use Grpc\ChannelCredentials;
use Inventory\CreateProductRequest;
use Inventory\DeleteProductRequest;
use Inventory\InventoryServiceClient;
use Inventory\PBEmpty;
use Inventory\StockRequest;
use Inventory\UpdateStockRequest;

class InventoryGrpcService
{
    protected InventoryServiceClient $client;

    public function __construct()
    {
        $this->client = new InventoryServiceClient(
            env('INVENTORY_GRPC_ADDR', 'localhost:50051'),
            ['credentials' => ChannelCredentials::createInsecure()]
        );
    }

    private function run($call)
    {
        [$response, $status] = $call->wait();

        if ($status->code !== \Grpc\STATUS_OK) {
            if ($status->code === \Grpc\STATUS_UNAVAILABLE
                || $status->code === \Grpc\STATUS_DEADLINE_EXCEEDED) {
                throw new Exception('خدمة المستودع غير متاحة حالياً');
            }
            throw new Exception($status->details);
        }

        return $response;
    }

    private function opts(): array
    {
        return ['timeout' => 2000000];
    }

    private function toArray($p): array
    {
        return [
            'id'       => $p->getId(),
            'name'     => $p->getName(),
            'sku'      => $p->getSku(),
            'quantity' => $p->getQuantity(),
            'in_stock' => $p->getInStock(),
        ];
    }

    public function createProduct(array $data, array $metadata = [])
    {
        $req = new CreateProductRequest();
        $req->setName($data['name']);
        $req->setSku($data['sku'] ?? 'SKU-' . uniqid());
        $req->setInitialQuantity($data['initial_quantity'] ?? 0);

        return $this->toArray($this->run($this->client->CreateProduct($req, $metadata, $this->opts())));
    }

    public function updateStock(string $uuid, int $delta, array $metadata = [])
    {
        $req = new UpdateStockRequest();
        $req->setProductId($uuid);
        $req->setDelta($delta);

        return $this->toArray($this->run($this->client->UpdateStock($req, $metadata, $this->opts())));
    }

    public function deleteProduct(string $productId, array $metadata = [])
    {
        try {
            $req = new DeleteProductRequest();
            $req->setProductId($productId);
            $this->run($this->client->DeleteProduct($req, $metadata, $this->opts()));
        } catch (Exception $e) {
            // نفس السلوك القديم
        }
    }

    public function reserveStock(string $productId, int $quantity, array $metadata = [])
    {
        $req = new StockRequest();
        $req->setProductId($productId);
        $req->setQuantity($quantity);

        return $this->toArray($this->run($this->client->ReserveStock($req, $metadata, $this->opts())));
    }

    public function releaseStock(string $productId, int $quantity, array $metadata = [])
    {
        $req = new StockRequest();
        $req->setProductId($productId);
        $req->setQuantity($quantity);

        return $this->toArray($this->run($this->client->ReleaseStock($req, $metadata, $this->opts())));
    }

    public function checkStock(string $productId, int $quantity, array $metadata = []): bool
    {
        $req = new StockRequest();
        $req->setProductId($productId);
        $req->setQuantity($quantity);

        $res = $this->run($this->client->CheckStock($req, $metadata, $this->opts()));

        return (bool) $res->getInStock();
    }

    public function listProducts(array $metadata = [])
    {
        $res = $this->run($this->client->ListProducts(new PBEmpty(), $metadata, $this->opts()));

        $out = [];
        foreach ($res->getData() as $p) {
            $row = $this->toArray($p);
            $row['product_id'] = $row['sku'];
            $out[] = $row;
        }

        return $out;
    }
}