<div id='chart_div-{{ $id }}'></div>

<script type='text/javascript'>
    loadjs('https://www.gstatic.com/charts/loader.js', function() {
        google.charts.load('current', {'packages': ['geochart'], callback: function() {
                var data = new google.visualization.DataTable();
                data.addColumn('number', 'Latitude');
                data.addColumn('number', 'Longitude');
                data.addColumn('string', 'Label');
                data.addColumn('number', 'Status');
                data.addColumn('number', 'Size');
                data.addColumn({type: 'string', role: 'tooltip', 'p': {'html': true}});
                data.addRows(@json($locations));
                var options = {
                    region: '{{ $region }}',
                    resolution: '{{ $resolution }}',
                    displayMode: 'markers',
                    keepAspectRatio: 1,
                    magnifyingGlass: {enable: true, zoomFactor: 100},
                    colorAxis: {minValue: 0,  maxValue: 100, colors: ['green', 'yellow', 'red']},
                    markerOpacity: 0.90,
                    tooltip: {isHtml: true, trigger: 'selection'}
                };
                var chart = new google.visualization.GeoChart(document.getElementById('chart_div-{{ $id }}'));
                chart.draw(data, options);
                if (!window.ucGlobeBound) {
                    window.ucGlobeBound = true;
                    /* ucGlobeClose */
                    var ucCloseTip = function () {
                        document.querySelectorAll('.uc-gt-out').forEach(function (o) {
                            o.style.display = 'none';
                        });
                        try { chart.setSelection([]); } catch (err) {}
                    };
                    document.addEventListener('mousedown', function (e) {
                        var t = e.target;
                        if (t && t.closest && (t.closest('.google-visualization-tooltip') || t.closest('.uc-gt-out'))) { return; }
                        ucCloseTip();
                    }, true);
                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape') { ucCloseTip(); }
                    });
                    document.addEventListener('click', function (e) {
                        var b = e.target && e.target.closest ? e.target.closest('.uc-gt') : null;
                        if (!b) { return; }
                        e.preventDefault();
                        e.stopPropagation();
                        var out = b.parentNode.parentNode.querySelector('.uc-gt-out');
                        if (!out) { return; }
                        out.style.display = 'block';
                        out.textContent = 'Menjalankan ' + b.dataset.tool + '...';
                        fetch('{{ url("device-tools") }}/' + b.dataset.id + '/' + b.dataset.tool, {credentials: 'same-origin'})
                            .then(function (r) { return r.ok ? r.text() : 'Error HTTP ' + r.status; })
                            .then(function (t) { out.textContent = t; })
                            .catch(function () { out.textContent = 'Gagal menghubungi server'; });
                    }, true);
                }
            }
        });
    });
</script>
