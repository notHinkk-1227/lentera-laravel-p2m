// Grafik jaringan kolaborasi di profil dosen. Datanya dari <script id="network-data">.
(function () {
    var el = document.getElementById('network');
    var source = document.getElementById('network-data');
    if (!el || !source || typeof d3 === 'undefined') { return; }

    var data = JSON.parse(source.textContent);
    var base = el.dataset.base;
    var w = el.clientWidth;
    var h = el.clientHeight;
    var svg = d3.select(el).append('svg').attr('width', '100%').attr('height', h).attr('viewBox', '0 0 ' + w + ' ' + h);

    var link = svg.append('g').selectAll('line').data(data.edges).join('line')
        .style('stroke', 'var(--bs-secondary-color)')
        .style('stroke-opacity', 0.3)
        .attr('stroke-width', function (d) { return 0.6 + Math.min(d.weight, 6) * 0.35; });

    var node = svg.append('g').selectAll('g').data(data.nodes).join('g')
        .style('cursor', function (d) { return d.isCenter ? 'default' : 'pointer'; })
        .on('click', function (event, d) { if (!d.isCenter) { window.location.href = base + '/' + encodeURIComponent(d.slug); } });

    node.append('circle')
        .attr('r', function (d) { return d.isCenter ? 16 : 8; })
        .style('fill', function (d) { return d.isCenter ? 'var(--accent)' : 'var(--bs-link-color)'; });
    node.append('title').text(function (d) { return d.name; });
    node.append('text')
        .text(function (d) { return d.name.split(' ')[0]; })
        .attr('text-anchor', 'middle').attr('font-size', 10)
        .attr('dy', function (d) { return (d.isCenter ? 16 : 8) + 11; })
        .style('fill', 'var(--bs-body-color)')
        .style('paint-order', 'stroke')
        .style('stroke', 'var(--bs-body-bg)')
        .style('stroke-width', '3px')
        .style('stroke-linejoin', 'round');

    var simulation = d3.forceSimulation(data.nodes)
        .force('link', d3.forceLink(data.edges).id(function (d) { return d.id; }).distance(95))
        .force('charge', d3.forceManyBody().strength(-320))
        .force('center', d3.forceCenter(w / 2, h / 2))
        .force('collide', d3.forceCollide(34))
        .on('tick', function () {
            data.nodes.forEach(function (d) {
                d.x = Math.max(30, Math.min(w - 30, d.x));
                d.y = Math.max(20, Math.min(h - 28, d.y));
            });
            link.attr('x1', function (d) { return d.source.x; }).attr('y1', function (d) { return d.source.y; })
                .attr('x2', function (d) { return d.target.x; }).attr('y2', function (d) { return d.target.y; });
            node.attr('transform', function (d) { return 'translate(' + d.x + ',' + d.y + ')'; });
        });

    node.call(d3.drag()
        .on('start', function (event, d) { if (!event.active) { simulation.alphaTarget(0.3).restart(); } d.fx = d.x; d.fy = d.y; })
        .on('drag', function (event, d) { d.fx = event.x; d.fy = event.y; })
        .on('end', function (event, d) { if (!event.active) { simulation.alphaTarget(0); } d.fx = null; d.fy = null; }));
})();
