@php $ucid = 'uc-tr-' . (int) $graph_port . '-' . $from; @endphp
<div style="width:100%">
<div id="{{ $ucid }}" style="width:100%;height:{{ max(120, (int) ($dimensions['y'] ?? 300) - 72) }}px"></div>
<div id="{{ $ucid }}-l"></div>
</div>
<script>
(function () {
    var el = document.getElementById("{{ $ucid }}");
    var lg = document.getElementById("{{ $ucid }}-l");
    var url = "{{ url('port-traffic/' . (int) $graph_port) }}?from={{ $from }}&to={{ $to }}";

    function bgOf(node) {
        while (node) {
            var c = getComputedStyle(node).backgroundColor;
            var m = c.match(/[\d.]+/g);
            if (m && m.length >= 3 && !(m.length >= 4 && +m[3] === 0)) {
                return [+m[0], +m[1], +m[2]];
            }
            node = node.parentElement;
        }
        return [255, 255, 255];
    }
    var bg = bgOf(el.parentElement);
    var dark = (0.299 * bg[0] + 0.587 * bg[1] + 0.114 * bg[2]) < 140;
    var base = dark ? [230, 230, 230] : [51, 51, 51];
    function tone(a) { return "rgba(" + base.join(",") + "," + a + ")"; }

    function pad(n) { return (n < 10 ? "0" : "") + n; }
    function ts(sec) {
        var d = new Date(sec * 1000);
        return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) + " " +
            pad(d.getHours()) + ":" + pad(d.getMinutes()) + ":" + pad(d.getSeconds());
    }
    function hm(sec) { var d = new Date(sec * 1000); return pad(d.getHours()) + ":" + pad(d.getMinutes()); }
    function dm(sec) { var d = new Date(sec * 1000); return pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }
    function red(s) { return '<span style="color:#e74c3c">' + s + '</span>'; }
    function auto(v) {
        if (v === null || v === undefined) { return "-"; }
        if (v >= 1e9) { return (v / 1e9).toFixed(2) + " Gbps"; }
        if (v >= 1e6) { return (v / 1e6).toFixed(2) + " Mbps"; }
        if (v >= 1e3) { return (v / 1e3).toFixed(2) + " kbps"; }
        return Math.round(v) + " bps";
    }

    function ticks(t0, t1) {
        var span = t1 - t0;
        if (span <= 0) { return null; }
        var steps = [60, 120, 300, 600, 900, 1800, 3600, 7200, 10800, 21600, 43200, 86400, 172800, 604800];
        var step = steps[steps.length - 1];
        for (var k = 0; k < steps.length; k++) {
            if (span / steps[k] <= 10) { step = steps[k]; break; }
        }
        var off = -new Date(t0 * 1000).getTimezoneOffset() * 60;
        var vals = [t0], txt = [red(dm(t0) + " " + hm(t0))];
        for (var s = Math.ceil((t0 + off) / step) * step - off; s < t1; s += step) {
            if (s - t0 < step * 0.6 || t1 - s < step * 0.6) { continue; }
            vals.push(s);
            txt.push(step >= 86400 ? dm(s) : (span > 129600 ? dm(s) + " " + hm(s) : hm(s)));
        }
        vals.push(t1);
        txt.push(red(dm(t1) + " " + hm(t1)));
        return {vals: vals.map(ts), txt: txt};
    }

    function draw(d) {
        var n = d.t.length, total = [], firstI = -1, lastI = -1;
        for (var i = 0; i < n; i++) {
            var a = d.rx[i], b = d.tx[i];
            if (a === null && b === null) { total.push(null); continue; }
            total.push((a || 0) + (b || 0));
            if (firstI < 0) { firstI = i; }
            lastI = i;
        }
        if (lastI < 0) {
            el.innerHTML = "<p style='padding:10px'>Belum ada data</p>";
            return;
        }

        function stats(arr) {
            var r = {now: arr[lastI], min: null, max: null, sum: 0, n: 0, minI: -1, maxI: -1};
            for (var i = firstI; i <= lastI; i++) {
                var v = arr[i];
                if (v === null) { continue; }
                r.sum += v; r.n++;
                if (r.maxI < 0 || v > r.max) { r.max = v; r.maxI = i; }
                if (r.minI < 0 || v < r.min) { r.min = v; r.minI = i; }
            }
            r.avg = r.n ? r.sum / r.n : null;
            return r;
        }
        var S = {total: stats(total), rx: stats(d.rx), tx: stats(d.tx)};

        var x = d.t.map(ts);
        var maxV = S.total.max, minV = S.total.min;
        var div = maxV >= 1e6 ? 1e6 : 1e3;
        var unit = maxV >= 1e6 ? "Mbps" : "kbps";
        var f = function (arr) {
            return arr.map(function (v) { return v === null ? null : v / div; });
        };
        var fmt = function (v) { return (v / div).toFixed(2) + " " + unit; };
        var tk = ticks(d.t[firstI], d.t[lastI]);

        var traces = [
            {x: x, y: f(total), name: "Total", mode: "lines", connectgaps: false,
             line: {color: tone(0.95), width: 1.5}, fill: "tozeroy", fillcolor: tone(0.08),
             hovertemplate: "%{y:.2f} " + unit},
            {x: x, y: f(d.rx), name: "In", mode: "lines", connectgaps: false,
             line: {color: "#2a9d8f", width: 1.5}, hovertemplate: "%{y:.2f} " + unit},
            {x: x, y: f(d.tx), name: "Out", mode: "lines", connectgaps: false,
             line: {color: "#e94f8a", width: 1.5}, hovertemplate: "%{y:.2f} " + unit}
        ];

        var xaxis = {type: "date", range: [x[firstI], x[lastI]], tickangle: -90, gridcolor: tone(0.15), linecolor: tone(0.4), automargin: true};
        if (tk) { xaxis.tickmode = "array"; xaxis.tickvals = tk.vals; xaxis.ticktext = tk.txt; }

        var layout = {
            margin: {l: 50, r: 25, t: 25, b: 40},
            paper_bgcolor: "rgba(0,0,0,0)", plot_bgcolor: "rgba(0,0,0,0)",
            font: {color: tone(0.9), size: 11},
            hovermode: "x unified",
            hoverlabel: {bgcolor: dark ? "#1f2328" : "#ffffff", bordercolor: tone(0.4), font: {color: dark ? "#e6e6e6" : "#333333"}},
            showlegend: false,
            xaxis: xaxis,
            yaxis: {title: {text: unit}, rangemode: "tozero", gridcolor: tone(0.15), linecolor: tone(0.4), automargin: true},
            annotations: [
                {x: x[S.total.maxI], y: maxV / div, text: "Max: " + fmt(maxV), showarrow: false, yshift: 12,
                 font: {size: 11, color: tone(0.9)}},
                {x: x[S.total.minI], y: minV / div, text: "Min: " + fmt(minV), showarrow: false, yshift: -12,
                 font: {size: 11, color: tone(0.9)}}
            ]
        };

        Plotly.newPlot(el, traces, layout, {displayModeBar: false, responsive: true});

        var th = "padding:2px 8px;text-align:right;font-weight:normal;opacity:.7";
        var td = "padding:2px 8px;text-align:right;white-space:nowrap";
        var rows = [["Total", tone(0.95), S.total], ["In", "#2a9d8f", S.rx], ["Out", "#e94f8a", S.tx]];
        var h = "<table style='width:100%;border-collapse:collapse;font-size:11px;color:" + tone(0.9) + "'>" +
            "<tr style='border-bottom:1px solid " + tone(0.2) + "'><th style='" + th + ";text-align:left'></th>" +
            "<th style='" + th + "'>Now (" + hm(d.t[lastI]) + ")</th><th style='" + th + "'>Min</th><th style='" + th + "'>Avg</th><th style='" + th + "'>Max</th></tr>";
        rows.forEach(function (r) {
            h += "<tr><td style='padding:2px 8px'><span style='display:inline-block;width:14px;height:3px;margin-right:6px;vertical-align:middle;background:" + r[1] + "'></span>" + r[0] + "</td>" +
                "<td style='" + td + ";font-weight:bold'>" + auto(r[2].now) + "</td>" +
                "<td style='" + td + "'>" + auto(r[2].min) + "</td>" +
                "<td style='" + td + "'>" + auto(r[2].avg) + "</td>" +
                "<td style='" + td + "'>" + auto(r[2].max) + "</td></tr>";
        });
        lg.innerHTML = h + "</table>";
    }

    function run() {
        fetch(url, {credentials: "same-origin"})
            .then(function (r) { return r.json(); })
            .then(draw)
            .catch(function () {
                el.innerHTML = "<p style='padding:10px'>Gagal memuat data grafik</p>";
            });
    }

    if (window.Plotly) { run(); } else { loadjs("https://cdn.plot.ly/plotly-basic-2.35.2.min.js", run); }
})();
</script>
<!-- uc-traffic v2 -->
