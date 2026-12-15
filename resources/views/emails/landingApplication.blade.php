<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color: #1f2937;">
    <h2>New {{ $application->type === 'vendor' ? 'seller' : 'delivery partner' }} application</h2>
    <table cellpadding="6" style="border-collapse: collapse;">
        <tr><td><strong>Name</strong></td><td>{{ $application->name }}</td></tr>
        <tr><td><strong>Phone</strong></td><td>{{ $application->phone }}</td></tr>
        <tr><td><strong>Email</strong></td><td>{{ $application->email ?: '-' }}</td></tr>
        <tr><td><strong>City or area</strong></td><td>{{ $application->city ?: '-' }}</td></tr>
        <tr><td><strong>{{ $application->type === 'vendor' ? 'Store name' : 'Vehicle' }}</strong></td><td>{{ $application->business ?: '-' }}</td></tr>
        @if($application->module)
            <tr><td><strong>Module</strong></td><td>{{ $application->module }}</td></tr>
        @endif
        <tr><td><strong>Message</strong></td><td>{{ $application->message ?: '-' }}</td></tr>
    </table>
    <p>Review it in the admin panel under CMS &rarr; Applications.</p>
</body>
</html>
