<table>
    <thead>
        <tr>
            @if(($subtype ?? 'pending') === 'pending')
                <th>Driver ID</th>
                <th>Driver</th>
                <th>Mobile</th>
                <th>Outstanding</th>
                <th>Lifetime Collected</th>
                <th>Lifetime Remitted</th>
                <th>Last COD</th>
                <th>Last Settlement</th>
                <th>Blocked</th>
            @elseif(($subtype ?? '') === 'paid')
                <th>Reference</th>
                <th>Driver ID</th>
                <th>Driver</th>
                <th>Amount</th>
                <th>Method</th>
                <th>Paid At</th>
            @else
                <th>Reference</th>
                <th>Driver ID</th>
                <th>Driver</th>
                <th>Amount</th>
                <th>Method</th>
                <th>Status</th>
                <th>Paid At</th>
                <th>Created At</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                @if(($subtype ?? 'pending') === 'pending')
                    <td>{{ $row['driver_id'] ?? '' }}</td>
                    <td>{{ $row['driver_name'] ?? '' }}</td>
                    <td>{{ $row['mobile'] ?? '' }}</td>
                    <td>{{ $row['outstanding_amount'] ?? 0 }}</td>
                    <td>{{ $row['lifetime_collected'] ?? 0 }}</td>
                    <td>{{ $row['lifetime_remitted'] ?? 0 }}</td>
                    <td>{{ $row['last_cod_at'] ?? '' }}</td>
                    <td>{{ $row['last_settlement_at'] ?? '' }}</td>
                    <td>{{ $row['blocked'] ?? '' }}</td>
                @elseif(($subtype ?? '') === 'paid')
                    <td>{{ $row['reference_no'] ?? '' }}</td>
                    <td>{{ $row['driver_id'] ?? '' }}</td>
                    <td>{{ $row['driver_name'] ?? '' }}</td>
                    <td>{{ $row['amount'] ?? 0 }}</td>
                    <td>{{ $row['method'] ?? '' }}</td>
                    <td>{{ $row['paid_at'] ?? '' }}</td>
                @else
                    <td>{{ $row['reference_no'] ?? '' }}</td>
                    <td>{{ $row['driver_id'] ?? '' }}</td>
                    <td>{{ $row['driver_name'] ?? '' }}</td>
                    <td>{{ $row['amount'] ?? 0 }}</td>
                    <td>{{ $row['method'] ?? '' }}</td>
                    <td>{{ $row['status'] ?? '' }}</td>
                    <td>{{ $row['paid_at'] ?? '' }}</td>
                    <td>{{ $row['created_at'] ?? '' }}</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="9">No COD records found</td></tr>
        @endforelse
    </tbody>
</table>
