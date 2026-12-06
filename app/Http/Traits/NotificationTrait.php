<?php

namespace App\Http\Traits;

trait NotificationTrait
{

      function sendNotification($data_send=array(),$users=array(),$app = "client"){
        if (!in_array($app, ['client', 'store'], true)) {
            throw new \InvalidArgumentException('Invalid notification app type.');
        }
        // Read cached Laravel config, not env() at request time.
        $appId = config('notification_delivery.'.$app.'.app_id');
        $token = config('notification_delivery.'.$app.'.token');
        if (!$appId || !$token) {
            throw new \RuntimeException('OneSignal credentials are missing for the '.$app.' app.');
        }
        
        $content =
        [
            "ar" => $data_send["body_ar"],
            "en" => $data_send["body_en"]
        ];
        
        $headings=
        [
            "ar" => $data_send["title_ar"],
            "en" => $data_send["title_en"]
        ]; 
        

        $fields = array(
            'app_id' => $appId,
            'data' => $data_send,
            'isAndroid' => true,
            'isIos' => true,
            'content_available' => true,
            //'large_icon' =>"ic_launcher_round.png",
            'contents' => $content,
            'headings'=> $headings
        );
        
        if(empty($users))
        {
            $fields['included_segments']=array('All');
        } else
        {
            $fields['include_subscription_ids'] = $users;
        }

        $response = \Illuminate\Support\Facades\Http::withHeaders([
            'Authorization' => 'Key '.$token,
        ])->acceptJson()->connectTimeout(5)->timeout(15)
            ->post('https://api.onesignal.com/notifications', $fields);

        $result = $response->json();
        if (!$response->successful() || empty($result['id'])) {
            \Illuminate\Support\Facades\Log::error('OneSignal rejected notification', [
                'app' => $app,
                'status' => $response->status(),
            ]);
            throw new \RuntimeException('OneSignal did not accept the notification.');
        }

        return $response->body();
    }

}
