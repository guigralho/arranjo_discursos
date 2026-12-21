<!DOCTYPE html>
<html lang="pt-BR">
    <head>
        <meta charset="UTF-8" />
        <title>Pedido de discursos - {{ $schedule->congregation }}</title>
        <style>
            html {
                font-family: DejaVu Sans, Arial, sans-serif;
                font-size: 11px;
                color: #1c2125;
            }

            h1 {
                font-size: 18px;
                margin: 0 0 4px;
                color: #0a4652;
            }

            h2 {
                font-size: 13px;
                margin: 22px 0 8px;
                padding-bottom: 4px;
                border-bottom: 1px solid #b4e4ee;
                color: #0a4652;
            }

            .meta {
                color: #5b6670;
                margin: 0;
            }

            table {
                width: 100%;
                border-collapse: collapse;
            }

            th,
            td {
                text-align: left;
                padding: 5px 6px;
                border-bottom: 1px solid #e3e7ea;
                vertical-align: top;
            }

            th {
                font-size: 10px;
                color: #5b6670;
                font-weight: bold;
            }

            .speaker {
                page-break-inside: avoid;
                margin-bottom: 10px;
            }

            .speaker-name {
                font-weight: bold;
                font-size: 12px;
                margin: 0 0 4px;
            }

            .number {
                width: 40px;
                white-space: nowrap;
            }

            .empty {
                color: #905e09;
                font-style: italic;
            }

            .blank {
                color: #a3acb3;
            }
        </style>
    </head>
    <body>
        <h1>Pedido de discursos - {{ $schedule->translated_month }}</h1>
        <p class="meta">De: Congregação {{ $congregation }} &middot; Para: {{ $schedule->congregation }}</p>

        <h2>Nossos oradores e os temas que prepararam</h2>
        @foreach($speakers as $index => $speaker)
            <div class="speaker">
                <p class="speaker-name">{{ $index + 1 }}) {{ $speaker->name }}</p>
                @if($speaker->speeches->isEmpty())
                    <p class="empty">Nenhum tema cadastrado</p>
                @else
                    <table>
                        @foreach($speaker->speeches as $speech)
                            <tr>
                                <td class="number">{{ $speech->number }}</td>
                                <td>{{ $speech->theme }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        @endforeach

        @if(count($ourDates))
            <h2>Nossas datas para os seus oradores</h2>
            <table>
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Dia</th>
                        <th>Seu orador</th>
                        <th>Nº do tema</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($ourDates as $day)
                        <tr>
                            <td>{{ $day['date'] }}</td>
                            <td>{{ $day['weekday'] }}</td>
                            <td class="blank">______________________</td>
                            <td class="blank">______</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if($recentSpeeches->isNotEmpty())
            <h2>Temas já feitos aqui nos últimos 2 anos (evitar)</h2>
            <table>
                <thead>
                    <tr>
                        <th class="number">Nº</th>
                        <th>Tema</th>
                        <th>Última vez</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($recentSpeeches as $speech)
                        <tr>
                            <td class="number">{{ $speech['number'] }}</td>
                            <td>{{ $speech['theme'] }}</td>
                            <td>{{ $speech['last_date'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </body>
</html>
