<table>
    <thead>
        <tr>
            <th>Reference</th>
            <th>Store</th>
            <th>Period From</th>
            <th>Period To</th>
            <th>Orders</th>
            <th>Amount</th>
            <th>Status</th>
            <th>Paid At</th>
            <th>Created At</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row['reference_no'] ?? '' }}</td>
                <td>{{ $row['store_name'] ?? '' }}</td>
                <td>{{ $row['period_from'] ?? '' }}</td>
                <td>{{ $row['period_to'] ?? '' }}</td>
                <td>{{ $row['order_count'] ?? 0 }}</td>
                <td>{{ $row['amount'] ?? 0 }}</td>
                <td>{{ $row['status'] ?? '' }}</td>
                <td>{{ $row['paid_at'] ?? '' }}</td>
                <td>{{ $row['created_at'] ?? '' }}</td>
            </tr>
        @empty
            <tr><td colspan="9">No payouts found</td></tr>
        @endforelse
    </tbody>
</table>
