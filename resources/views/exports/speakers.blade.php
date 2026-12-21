<table>
    <tbody>
    <tr>
        <td style="text-align: center; font-size: 14px; font-weight: bold">Oradores - Congregação {{ $congregation_name }}</td>
    </tr>
    @foreach($speakers as $speaker)
        <tr>
            <td style="font-weight: bold">{{ $speaker->name }}</td>
        </tr>
        <tr>
            <td>Temas</td>
        </tr>
        @forelse($speaker->speeches as $speech)
            <tr>
                <td>{{ $speech->number }} - {{ $speech->theme }}</td>
            </tr>
        @empty
            <tr>
                <td style="font-style: italic">Nenhum tema cadastrado</td>
            </tr>
        @endforelse
        <tr>
            <td></td>
        </tr>
    @endforeach
    </tbody>
</table>
