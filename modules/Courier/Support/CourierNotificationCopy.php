<?php

namespace Modules\Courier\Support;

/**
 * @group Courier-Support-Notification-Copy
 *
 * The customer push notifications courier sends, and their built-in wording per language. An admin can edit
 * the wording (and switch a notification off) from the notification channels page: a row there for the topic
 * takes over from these defaults. Placeholders: {name} {order_no} {driver} {fee}.
 */
class CourierNotificationCopy
{
    public const PLACED = 'placed';
    public const DRIVER_ASSIGNED = 'driver_assigned';
    public const PICKED_UP = 'picked_up';
    public const DELIVERED = 'delivered';
    public const PICKUP_FAILED = 'pickup_failed';
    public const DELIVERY_FAILED = 'delivery_failed';
    public const CANCELLED = 'cancelled';
    public const NO_DRIVER = 'no_driver';
    public const RETURN_STARTED = 'return_started';
    public const RETURNED = 'returned';
    public const RETURN_FAILED = 'return_failed';
    public const RATING_THANKS = 'rating_thanks';
    public const TIP_THANKS = 'tip_thanks';
    public const DISPUTE_APPROVED = 'dispute_approved';
    public const DISPUTE_REJECTED = 'dispute_rejected';

    /** Event => the topic name on the notification channels page. */
    public const TOPICS = [
        self::PLACED => 'Courier Customer Order Placed',
        self::DRIVER_ASSIGNED => 'Courier Customer Driver Assigned',
        self::PICKED_UP => 'Courier Customer Parcel Picked Up',
        self::DELIVERED => 'Courier Customer Parcel Delivered',
        self::PICKUP_FAILED => 'Courier Customer Pickup Failed',
        self::DELIVERY_FAILED => 'Courier Customer Delivery Failed',
        self::CANCELLED => 'Courier Customer Order Cancelled',
        self::NO_DRIVER => 'Courier Customer No Driver Found',
        self::RETURN_STARTED => 'Courier Customer Return Started',
        self::RETURNED => 'Courier Customer Parcel Returned',
        self::RETURN_FAILED => 'Courier Customer Return Failed',
        self::RATING_THANKS => 'Courier Customer Rating Thanks',
        self::TIP_THANKS => 'Courier Customer Tip Thanks',
        self::DISPUTE_APPROVED => 'Courier Customer Problem Refunded',
        self::DISPUTE_REJECTED => 'Courier Customer Problem Declined',
    ];

    /** @return list<string> */
    public static function locales(): array
    {
        return ['en', 'es', 'ar', 'fr'];
    }

    /** @return array<string, array<string, array{0: string, 1: string}>> event => locale => [title, body] */
    public static function defaults(): array
    {
        return [
            self::PLACED => [
                'en' => ['Parcel booked', 'Your parcel order #{order_no} is booked. We are finding a driver.'],
                'es' => ['Paquete reservado', 'Tu pedido #{order_no} está reservado. Estamos buscando un conductor.'],
                'ar' => ['تم حجز الطرد', 'تم حجز طلبك #{order_no}. نبحث عن سائق.'],
                'fr' => ['Colis réservé', 'Votre commande #{order_no} est réservée. Nous cherchons un livreur.'],
            ],
            self::DRIVER_ASSIGNED => [
                'en' => ['Driver on the way', '{driver} is on the way to pick up your parcel #{order_no}.'],
                'es' => ['Conductor en camino', '{driver} va en camino a recoger tu paquete #{order_no}.'],
                'ar' => ['السائق في الطريق', '{driver} في الطريق لاستلام طردك #{order_no}.'],
                'fr' => ['Livreur en route', '{driver} est en route pour récupérer votre colis #{order_no}.'],
            ],
            self::PICKED_UP => [
                'en' => ['Parcel picked up', 'Your parcel #{order_no} has been picked up and is on its way.'],
                'es' => ['Paquete recogido', 'Tu paquete #{order_no} ya fue recogido y va en camino.'],
                'ar' => ['تم استلام الطرد', 'تم استلام طردك #{order_no} وهو في الطريق.'],
                'fr' => ['Colis récupéré', 'Votre colis #{order_no} a été récupéré et est en route.'],
            ],
            self::DELIVERED => [
                'en' => ['Parcel delivered', 'Your parcel #{order_no} was delivered. Tap to rate your driver.'],
                'es' => ['Paquete entregado', 'Tu paquete #{order_no} fue entregado. Toca para valorar al conductor.'],
                'ar' => ['تم تسليم الطرد', 'تم تسليم طردك #{order_no}. اضغط لتقييم السائق.'],
                'fr' => ['Colis livré', 'Votre colis #{order_no} a été livré. Touchez pour noter le livreur.'],
            ],
            self::PICKUP_FAILED => [
                'en' => ['Pickup not completed', 'The driver could not pick up your parcel for order #{order_no}. Tap for details.'],
                'es' => ['Recogida no completada', 'El conductor no pudo recoger tu paquete del pedido #{order_no}. Toca para ver detalles.'],
                'ar' => ['لم يكتمل الاستلام', 'تعذّر على السائق استلام طردك للطلب #{order_no}. اضغط للتفاصيل.'],
                'fr' => ['Récupération non effectuée', 'Le livreur n’a pas pu récupérer votre colis pour la commande #{order_no}. Touchez pour les détails.'],
            ],
            self::DELIVERY_FAILED => [
                'en' => ['Delivery not completed', 'We could not deliver a parcel from order #{order_no}. Tap for details.'],
                'es' => ['Entrega no completada', 'No pudimos entregar un paquete del pedido #{order_no}. Toca para ver detalles.'],
                'ar' => ['لم يكتمل التسليم', 'تعذّر تسليم طرد من الطلب #{order_no}. اضغط للتفاصيل.'],
                'fr' => ['Livraison non effectuée', 'Nous n’avons pas pu livrer un colis de la commande #{order_no}. Touchez pour les détails.'],
            ],
            self::CANCELLED => [
                'en' => ['Order cancelled', 'Your parcel order #{order_no} was cancelled.'],
                'es' => ['Pedido cancelado', 'Tu pedido #{order_no} fue cancelado.'],
                'ar' => ['تم إلغاء الطلب', 'تم إلغاء طلبك #{order_no}.'],
                'fr' => ['Commande annulée', 'Votre commande #{order_no} a été annulée.'],
            ],
            self::NO_DRIVER => [
                'en' => ['No driver found', 'We could not find a driver for #{order_no}. Any payment has been refunded.'],
                'es' => ['Sin conductor disponible', 'No encontramos conductor para #{order_no}. Cualquier pago fue reembolsado.'],
                'ar' => ['لم يُعثر على سائق', 'لم نجد سائقًا للطلب #{order_no}. تم رد أي مبلغ مدفوع.'],
                'fr' => ['Aucun livreur trouvé', 'Nous n’avons pas trouvé de livreur pour #{order_no}. Tout paiement a été remboursé.'],
            ],
            self::RETURN_STARTED => [
                'en' => ['Your parcel is coming back', 'We could not deliver #{order_no}. {driver} is bringing it back to you. Return fee: {fee}.'],
                'es' => ['Tu paquete vuelve contigo', 'No pudimos entregar #{order_no}. {driver} te lo devuelve. Tarifa de devolución: {fee}.'],
                'ar' => ['طردك في طريق العودة', 'تعذّر تسليم #{order_no}. {driver} يعيده إليك. رسوم الإرجاع: {fee}.'],
                'fr' => ['Votre colis revient', 'Nous n’avons pas pu livrer #{order_no}. {driver} vous le rapporte. Frais de retour : {fee}.'],
            ],
            self::RETURNED => [
                'en' => ['Parcel back with you', 'Your parcel from order #{order_no} is back with you.'],
                'es' => ['Paquete de vuelta contigo', 'Tu paquete del pedido #{order_no} ya está contigo.'],
                'ar' => ['عاد الطرد إليك', 'عاد طردك من الطلب #{order_no} إليك.'],
                'fr' => ['Colis de retour', 'Votre colis de la commande #{order_no} vous a été rendu.'],
            ],
            self::RETURN_FAILED => [
                'en' => ['Return not completed', 'We could not complete the return for #{order_no}. Our team will contact you.'],
                'es' => ['Devolución no completada', 'No pudimos completar la devolución de #{order_no}. Nuestro equipo te contactará.'],
                'ar' => ['لم يكتمل الإرجاع', 'تعذّر إكمال إرجاع #{order_no}. سيتواصل معك فريقنا.'],
                'fr' => ['Retour non effectué', 'Nous n’avons pas pu effectuer le retour de #{order_no}. Notre équipe vous contactera.'],
            ],
            self::RATING_THANKS => [
                'en' => ['Thanks for your feedback', 'Thank you for rating your delivery #{order_no}.'],
                'es' => ['Gracias por tu opinión', 'Gracias por valorar tu entrega #{order_no}.'],
                'ar' => ['شكرًا على ملاحظاتك', 'شكرًا لتقييم توصيلك #{order_no}.'],
                'fr' => ['Merci pour votre avis', 'Merci d’avoir noté votre livraison #{order_no}.'],
            ],
            self::TIP_THANKS => [
                'en' => ['Tip sent', 'Your tip for order #{order_no} reached {driver}. Thank you!'],
                'es' => ['Propina enviada', 'Tu propina del pedido #{order_no} llegó a {driver}. ¡Gracias!'],
                'ar' => ['تم إرسال البقشيش', 'وصل بقشيشك للطلب #{order_no} إلى {driver}. شكرًا لك!'],
                'fr' => ['Pourboire envoyé', 'Votre pourboire pour la commande #{order_no} a été remis à {driver}. Merci !'],
            ],
            self::DISPUTE_APPROVED => [
                'en' => ['Refund on its way', 'We looked into order #{order_no} and put {fee} back in your wallet. Sorry about that.'],
                'es' => ['Reembolso realizado', 'Revisamos el pedido #{order_no} y devolvimos {fee} a tu monedero. Disculpa las molestias.'],
                'ar' => ['تم الاسترداد', 'راجعنا الطلب #{order_no} وأعدنا {fee} إلى محفظتك. نعتذر عن ذلك.'],
                'fr' => ['Remboursement effectué', 'Nous avons examiné la commande #{order_no} et remis {fee} dans votre portefeuille. Désolés.'],
            ],
            self::DISPUTE_REJECTED => [
                'en' => ['Problem report reviewed', 'We looked into order #{order_no} and could not offer a refund. Open the order to see why.'],
                'es' => ['Reporte revisado', 'Revisamos el pedido #{order_no} y no pudimos ofrecer un reembolso. Abre el pedido para ver el motivo.'],
                'ar' => ['تمت مراجعة البلاغ', 'راجعنا الطلب #{order_no} ولم نتمكن من تقديم استرداد. افتح الطلب لمعرفة السبب.'],
                'fr' => ['Signalement examiné', 'Nous avons examiné la commande #{order_no} sans pouvoir proposer de remboursement. Ouvrez la commande pour voir pourquoi.'],
            ],
        ];
    }
}
