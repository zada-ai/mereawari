<table>
    <thead>
        <tr>
            @if(($subtype ?? 'refunds') === 'cancellations')
                <th>Order No</th>
                <th>Store</th>
                <th>Stage</th>
                <th>Reason</th>
                <th>Tag</th>
                <th>Cancelled By</th>
                <th>Cancelled At</th>
                <th>Fee Charged</th>
                <th>Refund Amount</th>
            @else
                <th>Order No</th>
                <th>Store</th>
                <th>User</th>
                <th>Original Amount</th>
                <th>Cancellation Fee</th>
                <th>Refund Amount</th>
                <th>Gateway</th>
                <th>Status</th>
                <th>Processed At</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                @if(($subtype ?? 'refunds') === 'cancellations')
                    <td>{{ $row['order_no'] ?? '' }}</td>
                    <td>{{ $row['store_name'] ?? '' }}</td>
                    <td>{{ $row['stage'] ?? '' }}</td>
                    <td>{{ $row['reason'] ?? '' }}</td>
                    <td>{{ $row['analytics_tag'] ?? '' }}</td>
                    <td>{{ $row['cancelled_by'] ?? '' }}</td>
                    <td>{{ $row['cancelled_at'] ?? '' }}</td>
                    <td>{{ $row['fee_charged'] ?? 0 }}</td>
                    <td>{{ $row['refund_amount'] ?? 0 }}</td>
                @else
                    <td>{{ $row['order_no'] ?? '' }}</td>
                    <td>{{ $row['store_name'] ?? '' }}</td>
                    <td>{{ $row['user_name'] ?? '' }}</td>
                    <td>{{ $row['original_amount'] ?? 0 }}</td>
                    <td>{{ $row['cancellation_fee'] ?? 0 }}</td>
                    <td>{{ $row['refund_amount'] ?? 0 }}</td>
                    <td>{{ $row['gateway'] ?? '' }}</td>
                    <td>{{ $row['status'] ?? '' }}</td>
                    <td>{{ $row['processed_at'] ?? '' }}</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="9">No records found</td></tr>
        @endforelse
    </tbody>
</table>
