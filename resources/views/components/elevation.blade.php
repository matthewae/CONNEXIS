{{-- A building elevation under construction: finished bays, scaffolding, and a tower crane. --}}
<svg {{ $attributes }} viewBox="0 0 800 420" preserveAspectRatio="xMidYMax slice" fill="none" aria-hidden="true">
    <g fill="#154C4A">
        <path d="M60 420V210h150v210zM210 420V130h170v290z"/>
    </g>
    <g fill="#0E3A39">
        @foreach ([230, 280, 330, 380] as $y)
            @foreach ([80, 124, 168] as $x)
                <path d="M{{ $x }} {{ $y }}h22v28h-22z"/>
            @endforeach
        @endforeach
        @foreach ([152, 202, 252, 302, 352] as $y)
            @foreach ([234, 284, 334] as $x)
                <path d="M{{ $x }} {{ $y }}h24v28h-24z"/>
            @endforeach
        @endforeach
    </g>
    <g stroke="#2C6462" stroke-width="3">
        <path d="M400 420V180M460 420V180M520 420V180M580 420V180M400 180h180M400 240h180M400 300h180M400 360h180"/>
        <path d="M400 240l60-60M460 240l60-60M520 240l60-60M400 300l60-60M460 300l60-60M520 300l60-60M400 360l60-60M460 360l60-60M520 360l60-60" stroke-width="1.5"/>
    </g>
    <g stroke="#8FD0C6" stroke-width="3">
        <path d="M660 420V40M684 420V40M440 60h330M672 8L460 60M672 8l90 52M660 40h24"/>
        <path d="M660 90l24-30M660 120l24-30M660 150l24-30M660 180l24-30M660 210l24-30M660 240l24-30M660 270l24-30M660 300l24-30M660 330l24-30M660 360l24-30M660 390l24-30M660 420l24-30" stroke-width="1.5"/>
        <path d="M500 60v78"/>
    </g>
    <path d="M462 138h76v14h-76z" fill="#FFC814"/>
</svg>
