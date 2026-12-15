<table>
    <thead>
        <tr>
            <th>Order No</th>
            <th>Created At</th>
            <th>Store</th>
            <th>Zone</th>
            <th>Customer</th>
            <th>Status</th>
            <th>Channel</th>
            <th>Payment</th>
            <th>Items</th>
            <th>Base Price</th>
            <th>Delivery Fee</th>
            <th>Tax</th>
            <th>Discount</th>
            <th>Total</th>
            <th>Store Net</th>
            <th>Commission</th>
            <th>Promo Discount</th>
            <th>Driver</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row['order_no'] ?? '' }}</td>
                <td>{{ $row['created_at'] ?? '' }}</td>
                <td>{{ $row['store_name'] ?? '' }}</td>
                <td>{{ $row['zone'] ?? '' }}</td>
                <td>{{ $row['customer'] ?? '' }}</td>
                <td>{{ $row['status'] ?? '' }}</td>
                <td>{{ $row['channel'] ?? '' }}</td>
                <td>{{ $row['payment_method'] ?? '' }}</td>
                <td>{{ $row['items_count'] ?? 0 }}</td>
                <td>{{ $row['base_price'] ?? 0 }}</td>
                <td>{{ $row['delivery_fee'] ?? 0 }}</td>
                <td>{{ $row['service_tax'] ?? 0 }}</td>
                <td>{{ $row['discount'] ?? 0 }}</td>
                <td>{{ $row['total_price'] ?? 0 }}</td>
                <td>{{ $row['store_net_amount'] ?? 0 }}</td>
                <td>{{ $row['admin_commission_amount'] ?? 0 }}</td>
                <td>{{ $row['promo_discount'] ?? 0 }}</td>
                <td>{{ $row['driver_name'] ?? '' }}</td>
            </tr>
        @empty
            <tr><td colspan="18">No orders found</td></tr>
        @endforelse
    </tbody>
</table>
