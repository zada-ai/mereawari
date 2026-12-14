<?php

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Admin\Notification;
use App\Models\Admin\UserDriverNotification;
use App\Base\Constants\Auth\Role;
use App\Transformers\Common\NotificationTransformer;
use Modules\FoodDelivery\Models\FoodStoreStaff;

/**
 * @authenticated
 * @group Notification
 */
class ShowNotificationController extends BaseController
{
    /**
     * List Notification
     * @authenticated
     * @response
     * {
     *     "success": true,
     *     "message": "success",
     *     "data": [
     *      {
     *          "id" : "8841c737-357f-4f9a-ad8d-f585504e0694",
     *          "title" : "Title",
     *          "body" : "Body",
     *          "image": "https://scribe.knuckles.wtf/img/logo.png",
     *          "converted_created_at": "23rd Nov 04:07 PM"
     *      }
     * }
     */
    public function getNotifications()
    {
        $user = auth()->user();
        $notifications = Notification::query()->whereRaw('1 = 0');

        if (access()->hasRole('user')) {
            $user_id = auth()->user()->id;
            $user_notification = UserDriverNotification::where('user_id', $user_id)->pluck('notify_id');
            $notifications = Notification::whereIn('id', $user_notification)->orderBy('created_at', 'desc');
            UserDriverNotification::whereIn('user_id', [$user_id])->update(['is_read' => true]);
        } elseif ($user->hasRole('driver')) {
            $user_id = $user->driver->id;
            $user_notification = UserDriverNotification::where('driver_id', $user_id)->pluck('notify_id');
            $notifications = Notification::whereIn('id', $user_notification)->orderBy('created_at', 'desc');
            UserDriverNotification::whereIn('driver_id', [$user_id])->update(['is_read' => true]);
        } elseif ($user->hasRole('owner')) {
            $user_id = $user->owner->id;
            $user_notification = UserDriverNotification::where('owner_id', $user_id)->pluck('notify_id');
            $notifications = Notification::whereIn('id', $user_notification)->orderBy('created_at', 'desc');
            UserDriverNotification::whereIn('owner_id', [$user_id])->update(['is_read' => true]);
        } elseif ($this->isStorePortalActor($user)) {
            $user_id = $user->id;
            $user_notification = UserDriverNotification::where('user_id', $user_id)->pluck('notify_id');
            $notifications = Notification::whereIn('id', $user_notification)->orderBy('created_at', 'desc');
            UserDriverNotification::whereIn('user_id', [$user_id])->update(['is_read' => true]);
        }

        $result = filter($notifications, new NotificationTransformer())->paginate();

        return $this->respondSuccess($result);
    }

    /**
     * Unread Notification Count
     *
     * How many notifications the signed-in customer has not opened yet (the bell's dot on Home). Opening the list
     * marks them read. Anyone without notifications of their own gets 0.
     *
     * @authenticated
     * @response
     * {"success": true, "message": "success", "data": {"count": 3}}
     */
    public function unreadCount()
    {
        $count = UserDriverNotification::query()
            ->where('user_id', auth()->id())
            ->where('is_read', false)
            ->count();

        return $this->respondSuccess(['count' => $count]);
    }

    /**
     * Delete Notifications
     *
     * @authenticated
     * @response
     * {
     *     "success": true,
     *     "message": "success",
     * }
     */
    public function deleteNotification(Notification $notification)
    {
        $user = auth()->user();

        if (access()->hasRole('user')) {
            $notification->userNotification()->where('user_id', $user->id)->delete();
        } elseif ($user->hasRole('driver')) {
            $user_id = $user->driver->id;
            $notification->userNotification()->where('driver_id', $user_id)->delete();
        } elseif ($user->hasRole('owner')) {
            $user_id = $user->owner->id;
            $notification->userNotification()->where('owner_id', $user_id)->delete();
        } elseif ($this->isStorePortalActor($user)) {
            $notification->userNotification()->where('user_id', $user->id)->delete();
        }

        return $this->respondSuccess();
    }

    /**
     * Delete All user Notifications
     *
     * @authenticated
     * @response
     * {
     *     "success": true,
     *     "message": "success",
     * }
     */
    public function deleteAllNotification()
    {
        $user = auth()->user();

        if (access()->hasRole('user')) {
            UserDriverNotification::where('user_id', $user->id)->delete();
        } elseif ($user->hasRole('driver')) {
            $user_id = $user->driver->id;
            UserDriverNotification::where('driver_id', $user_id)->delete();
        } elseif ($user->hasRole('owner')) {
            $user_id = $user->owner->id;
            UserDriverNotification::where('owner_id', $user_id)->delete();
        } elseif ($this->isStorePortalActor($user)) {
            UserDriverNotification::where('user_id', $user->id)->delete();
        }

        return $this->respondSuccess();
    }

    /**
     * Store owners and active food-store staff share the user_id inbox.
     */
    private function isStorePortalActor($user): bool
    {
        if (! $user) {
            return false;
        }

        if (access()->hasRole(Role::STORE_OWNER) || $user->hasRole(Role::STORE_OWNER)) {
            return true;
        }

        return FoodStoreStaff::query()
            ->where('user_id', $user->id)
            ->where('active', true)
            ->exists();
    }
}
