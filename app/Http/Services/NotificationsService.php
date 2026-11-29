<?php

namespace App\Http\Services;

use App\Http\Traits\ResponsesTrait;
use App\Http\Traits\LoggedInUserTrait;
use App\Models\Notification;
use Illuminate\Http\Exceptions\HttpResponseException;

class NotificationsService
{

    use ResponsesTrait, LoggedInUserTrait;

    public function get()
    {

        return Notification::with('user')
            ->where('user_id', $this->getLoggedInUser()->id)->orderBy('created_at', 'DESC')->get();
    }

    public function getUnreadCount()
    {
        return Notification::where('user_id', $this->getLoggedInUser()->id)
            ->whereNull('read_at')
            ->count();
    }

    public function markAsRead($id)
    {
        $user = $this->getLoggedInUser();
        $notification = $this->getById($id);

        if ((int) $notification->user_id !== (int) $user->id) {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }

        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        return $notification;
    }

    public function getById($id)
    {

        $notification = Notification::find($id);
        if ($notification == null)
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist')));
        return $notification;
    }

    public function delete($id)
    {

        $notification = $this->getById($id);

        $this->canUserDeleteNotification($this->getLoggedInUser(), $notification);
        try {

            $notification->delete();
        } catch (\Exception $ex) {

            throw new HttpResponseException($this->apiResponse(null, false, __('validation.cannot_delete')));
        }
    }

    public function canUserDeleteNotification($user, $notification)
    {

        if ($user->role == "admin" || $user->id == $notification->user_id)
            return;
        else
            throw new HttpResponseException($this->apiResponse(status: false));
    }
}
