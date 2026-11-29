<?php

namespace App\Http\Services;

use App\Models\WeekDay;
use App\Models\StoreWorkingHour;
use App\Http\Traits\ResponsesTrait;
use App\Http\Traits\LoggedInUserTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Log;

class StoresWorkingHoursService
{

    use ResponsesTrait;
    use LoggedInUserTrait;

    public function get($storeId)
    {

        if( $storeId == null || $storeId == 0 || $this->isLoggedInUserStore())
            $storeId = $this->getLoggedInUserStoreId();

        $storeWorkingHours = WeekDay::leftJoin('store_working_hours', function ($join) use ($storeId) {
            $join->on('week_days.id', '=', 'store_working_hours.week_day_id')
                ->where('store_working_hours.store_id', $storeId);
        })
            ->orderByRaw('FIELD(week_days.id, 6, 7, 1, 2, 3, 4, 5)')
            ->select(
                'week_days.*',
                'store_working_hours.from',
                'store_working_hours.to',
                'store_working_hours.full_day'
            )
            ->get();

        return $storeWorkingHours;
    }

    public function attachToStores($stores)
    {
        if ($stores->isEmpty()) {
            return $stores;
        }

        $days = WeekDay::all()->sortBy(function ($day) {
            return array_search((int) $day->id, [6, 7, 1, 2, 3, 4, 5]);
        })->values();
        $hoursByStore = StoreWorkingHour::whereIn('store_id', $stores->modelKeys())
            ->get()->groupBy('store_id');

        foreach ($stores as $store) {
            $hoursByDay = $hoursByStore->get($store->getKey(), collect())->keyBy('week_day_id');
            $store->setAttribute('working_hours', $days->map(function ($day) use ($hoursByDay) {
                $hours = $hoursByDay->get($day->id);

                return array_merge($day->toArray(), [
                    'from' => $hours ? $hours->from : null,
                    'to' => $hours ? $hours->to : null,
                    'full_day' => $hours ? $hours->full_day : null,
                ]);
            })->all());
        }

        return $stores;
    }

    // this function updates the working hours of the logged-in user's store only
    public function updateMyWorkingHours($storeWorkingHoursList)
    {

        $storeId = $this->getLoggedInUserStoreId();


        // delete existing working hours
        StoreWorkingHour::where('store_id', $storeId)->delete();
        
        // create new working hours
        foreach ($storeWorkingHoursList as $storeWorkingHours) {
            $storeWorkingHours['store_id'] = $storeId;
            StoreWorkingHour::create($storeWorkingHours);
        }
        try {
        } catch (\Exception $ex) {

            throw new HttpResponseException($this->apiResponse(status: false));
        }
    }
}
