{{-- Best game per player on this deck (practice games left out). --}}
<section class="card">
    <h2>🏆 {{ __('app.leaderboard.title') }}</h2>
    @if ($leaderboard->isEmpty())
        <p class="muted small">{{ __('app.leaderboard.empty') }}</p>
    @else
        <table class="list leaderboard">
            <tbody>
                @foreach ($leaderboard as $rank => $best)
                    <tr @class(['me' => $best->user_id === auth()->id()])>
                        <td class="rank">{{ $rank + 1 }}</td>
                        <td>
                            <strong>{{ $best->user->name }}</strong>
                            <span class="small muted">{{ '@'.$best->user->username }}</span>
                        </td>
                        <td>
                            <div class="score">
                                <div class="bar"><span style="width: {{ $best->percent() }}%"></span></div>
                                {{ $best->correct }}/{{ $best->total }}
                            </div>
                        </td>
                        <td><x-stars :count="$best->stars" size="sm" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
