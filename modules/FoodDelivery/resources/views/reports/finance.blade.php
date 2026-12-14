@if(!empty($summary))
<table>
    <thead>
        <tr>
            <th>GMV</th>
            <th>Tax</th>
            <th>Delivery Fee</th>
            <th>Platform Delivery</th>
            <th>Driver Delivery</th>
            <th>Commission</th>
            <th>Promo Discount</th>
            <th>Store Net</th>
            <th>Refunds</th>
            <th>Net Platform Revenue</th>
            <th>Orders</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ $summary['gmv'] ?? 0 }}</td>
            <td>{{ $summary['tax'] ?? 0 }}</td>
            <td>{{ $summary['delivery_fee_total'] ?? 0 }}</td>
            <td>{{ $summary['delivery_fee_platform'] ?? 0 }}</td>
            <td>{{ $summary['delivery_fee_driver'] ?? 0 }}</td>
            <td>{{ $summary['admin_commission'] ?? 0 }}</td>
            <td>{{ $summary['promo_discount'] ?? 0 }}</td>
            <td>{{ $summary['store_net_total'] ?? 0 }}</td>
            <td>{{ $summary['refund_total'] ?? 0 }}</td>
            <td>{{ $summary['net_platform_revenue'] ?? 0 }}</td>
            <td>{{ $summary['order_count'] ?? 0 }}</td>
        </tr>
    </tbody>
</table>
<br>
@endif

<table>
    <thead>
        <tr>
            <th>Day</th>
            <th>Orders</th>
            <th>GMV</th>
            <th>Commission</th>
            <th>Tax</th>
            <th>Store Net</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row['day'] ?? '' }}</td>
                <td>{{ $row['orders_count'] ?? 0 }}</td>
                <td>{{ $row['gmv'] ?? 0 }}</td>
                <td>{{ $row['commission'] ?? 0 }}</td>
                <td>{{ $row['tax'] ?? 0 }}</td>
                <td>{{ $row['store_net'] ?? 0 }}</td>
            </tr>
        @empty
            <tr><td colspan="6">No data found</td></tr>
        @endforelse
    </tbody>
</table>
