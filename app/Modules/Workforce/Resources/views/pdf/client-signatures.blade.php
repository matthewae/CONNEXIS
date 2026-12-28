{{-- Places to sign for the company and for the client. --}}
<table class="signatures">
    <tr>
        <td style="width: 50%">Dibuat oleh<br>{{ $company->name() ?: 'CONNEXIS' }}<div class="space"></div>........................................</td>
        <td style="width: 50%">Diperiksa oleh<br>{{ $project->client->name }}<div class="space"></div>........................................</td>
    </tr>
</table>
