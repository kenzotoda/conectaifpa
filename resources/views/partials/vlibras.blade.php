{{--
    VLibras Widget (governo federal): tradução automática para Libras.
    Documentação: https://vlibras.gov.br/doc/widget/
    O script entra depois do carregamento da página, para não atrasar a primeira pintura.
    Se o script não carregar (rede, bloqueio), o site continua funcionando.
--}}
<div vw class="enabled">
    <div vw-access-button class="active"></div>
    <div vw-plugin-wrapper>
        <div class="vw-plugin-top-wrapper"></div>
    </div>
</div>
<script>
    (function () {
        function startVLibras() {
            try {
                if (window.VLibras && typeof window.VLibras.Widget === 'function') {
                    new window.VLibras.Widget('https://vlibras.gov.br/app');
                }
            } catch (e) { /* widget opcional */ }
        }

        function loadVLibras() {
            if (window.VLibras) {
                startVLibras();
                return;
            }

            var script = document.createElement('script');
            script.src = 'https://vlibras.gov.br/app/vlibras-plugin.js';
            script.async = true;
            script.onload = startVLibras;
            document.body.appendChild(script);
        }

        if (document.readyState === 'complete') {
            loadVLibras();
        } else {
            window.addEventListener('load', loadVLibras);
        }
    })();
</script>
