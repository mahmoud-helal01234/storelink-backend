<?php

namespace Tests\Unit;

use App\Http\Services\StoresWorkingHoursService;
use App\Models\Store;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

class StoreWorkingHoursTest extends TestCase
{
    public function test_store_hours_are_batched_isolated_and_include_unconfigured_days()
    {
        $originalResolver = Model::getConnectionResolver();
        $database = new Manager();
        $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database->bootEloquent();

        try {
            $connection = $database->getConnection();
            $connection->statement('CREATE TABLE week_days (id INTEGER, name_en TEXT, name_ar TEXT)');
            $connection->statement('CREATE TABLE store_working_hours (id INTEGER, store_id INTEGER, week_day_id INTEGER, "from" TEXT, "to" TEXT, full_day INTEGER)');
            foreach (range(1, 7) as $id) {
                $connection->table('week_days')->insert(['id' => $id, 'name_en' => 'Day '.$id, 'name_ar' => 'يوم '.$id]);
            }
            $connection->table('store_working_hours')->insert([
                ['id' => 10, 'store_id' => 101, 'week_day_id' => 6, 'from' => '09:00:00', 'to' => '22:00:00', 'full_day' => 0],
                ['id' => 11, 'store_id' => 202, 'week_day_id' => 6, 'from' => null, 'to' => null, 'full_day' => 1],
                ['id' => 12, 'store_id' => 101, 'week_day_id' => 7, 'from' => null, 'to' => null, 'full_day' => 0],
            ]);
            $stores = new Collection(array_map(function ($id) {
                return (new Store())->forceFill(['user_id' => $id]);
            }, [101, 202, 303]));
            $connection->enableQueryLog();

            $result = (new StoresWorkingHoursService())->attachToStores($stores)->toArray();

            $this->assertCount(2, $connection->getQueryLog());
            $this->assertSame([6, 7, 1, 2, 3, 4, 5], array_column($result[0]['working_hours'], 'id'));
            $this->assertSame('09:00:00', $result[0]['working_hours'][0]['from']);
            $this->assertSame('Day 6', $result[0]['working_hours'][0]['name_en']);
            $this->assertSame(0, $result[0]['working_hours'][1]['full_day']);
            $this->assertSame(1, $result[1]['working_hours'][0]['full_day']);
            $this->assertNull($result[2]['working_hours'][0]['full_day']);
            $this->assertNull($result[0]['working_hours'][2]['from']);
            $connection->flushQueryLog();
            $this->assertCount(0, (new StoresWorkingHoursService())->attachToStores(new Collection()));
            $this->assertCount(0, $connection->getQueryLog());
        } finally {
            if ($originalResolver) {
                Model::setConnectionResolver($originalResolver);
            } else {
                Model::unsetConnectionResolver();
            }
        }
    }
}
