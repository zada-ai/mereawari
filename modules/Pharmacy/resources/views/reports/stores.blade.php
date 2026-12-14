<table>
    <thead>
        <tr>
            <th>Store</th>
            <th>Zone</th>
            <th>Owner</th>
            <th>Total Orders</th>
            <th>Completed</th>
            <th>Cancelled</th>
            <th>Cancel Rate %</th>
            <th>GMV</th>
            <th>Store Net</th>
            <th>AOV</th>
            <th>Rating</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row['store_name'] ?? '' }}</td>
                <td>{{ $row['zone'] ?? '' }}</td>
                <td>{{ $row['owner'] ?? '' }}</td>
                <td>{{ $row['total_orders'] ?? 0 }}</td>
                <td>{{ $row['completed_orders'] ?? 0 }}</td>
                <td>{{ $row['cancelled_orders'] ?? 0 }}</td>
                <td>{{ $row['cancellation_rate'] ?? 0 }}</td>
                <td>{{ $row['gmv'] ?? 0 }}</td>
                <td>{{ $row['store_net'] ?? 0 }}</td>
                <td>{{ $row['avg_order_value'] ?? 0 }}</td>
                <td>{{ $row['rating'] ?? '' }}</td>
            </tr>
        @empty
            <tr><td colspan="11">No stores found</td></tr>
        @endforelse
    </tbody>
</table>
