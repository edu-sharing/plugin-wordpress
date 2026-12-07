/**
 * @package    filter_edusharing
 * @copyright  metaVentis GmbH — http://metaventis.com
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

(function(jquery) {

    !function () {
        function a(a, b) {
            var c = void 0 !== window.pageYOffset ? window.pageYOffset : (document.documentElement || document.body.parentNode || document.body).scrollTop,
                d = document.documentElement.clientHeight, e = c + d;
            b = b || 0;
            var f = a.getBoundingClientRect();
            if (0 === f.height) return !1;
            var g = f.top + c - b, h = f.bottom + c + b;
            return h > c && e > g
        }
        jquery.expr[":"]["near-viewport"] = function (b, c, d) {
            var e = parseInt(d[3]) || 0;
            return a(b, e)
        }
    }();
    jquery.ajaxSetup({cache: false});

    function renderEsObjectRs2(esObject) {
        esObject.removeAttr("data-type");
        const nodeId = esObject.attr("data-node");
        const resourceId = esObject.attr("data-resource");
        const version = esObject.attr("data-version");
        const containerId = esObject.attr("data-container");
        const usageId = esObject.attr("data-usage");
        const nonce = esObject.attr("data-nonce");
        const endpointUrl =
            `/wp-json/edusharing/v1/secured_node/` +
            `?nodeId=${encodeURIComponent(nodeId)}` +
            `&resourceId=${encodeURIComponent(resourceId)}` +
            `&containerId=${encodeURIComponent(containerId)}` +
            `&usageId=${encodeURIComponent(usageId)}` +
            `&version=${encodeURIComponent(version || '')}`;
        fetch(endpointUrl, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': nonce,
                'Accept': 'application/json',
            }
        }).then(async (res) => {
                const body = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(body?.message || `HTTP ${res.status}`);
                }
                return body;
            })
            .then(async(response) => {
                const eduUser = {
                    authorityName: "test",
                    firstName: null,
                    surName: null,
                    userEMail: null
                };
                if ('serviceWorker' in navigator) {
                    const swUrl = `${window.location.origin}/wp-content/plugins/edusharing/serviceWorker.php`;
                    await navigator.serviceWorker.register(swUrl, {scope: '/'});
                    await navigator.serviceWorker.ready;
                }
                const contentUrl = `${window.location.origin}/wp-json/edusharing/v1/redirect?_wpnonce=${nonce}`
                    + `&nodeId=${encodeURIComponent(nodeId)}`
                    + `&nodeVersion=${encodeURIComponent(version)}`
                    + `&resourceId=${encodeURIComponent(resourceId)}`
                    + `&containerId=${encodeURIComponent(containerId)}`
                    + `&usageId=${encodeURIComponent(usageId)}`;

                const renderComponent = document.createElement('edu-sharing-render');
                renderComponent.classList.add('edu-sharing-render');
                renderComponent.encoded_node = response.securedNode;
                renderComponent.signature = response.signature;
                renderComponent.jwt = response.jwt;
                renderComponent.render_url = response.renderingBaseUrl;
                renderComponent.encoded_user = btoa(JSON.stringify(eduUser));
                renderComponent.service_worker_url = '';
                renderComponent.activate_service_worker = false;
                renderComponent.assets_url = response.repoUrl + '/web-components/rendering-service/assets';
                renderComponent.resource_url = contentUrl;
                renderComponent.preview_url = response.previewUrl;
                renderComponent.signature_algorithm = response.signingAlgorithm;

                esObject.empty();
                esObject.css('width', (esObject.attr("data-width") || '') + 'px');
                esObject.append(renderComponent);
            })
            .catch((err) => {
                window.console.error('secured_node failed:', err);
                // The server's notice ("The given object could not be fetched. ...") in the
                // object's place, instead of a spinner that never ends.
                esObject.empty().addClass('eduNotice').text(err?.message || 'edu-sharing object not available');
            });
    }

    // data-type/data-url can also come from post HTML written by Contributors (data-* attributes pass
    // kses), so only ever load from this site's own edu-sharing proxy endpoint.
    function isAllowedProxyUrl(url) {
        try {
            const parsed = new URL(url, window.location.href);
            return parsed.origin === window.location.origin
                && parsed.pathname.endsWith('/wp-json/edusharing/v1/proxy/');
        } catch (e) {
            return false;
        }
    }

    function renderEsObject(esObject, wrapper) {
        if (esObject.attr("data-rs2")) {
            renderEsObjectRs2(esObject);
            return;
        }
        var url = esObject.attr("data-url");
        if (!url || !isAllowedProxyUrl(url)) {
            esObject.removeAttr("data-type");
            window.console.warn('edu-sharing: ignoring object with an unexpected data-url', url);
            return;
        }
        let width = 'auto';
        const urlParams = new URLSearchParams(url);
        if(urlParams.get('width')){
            width = urlParams.get('width');
        }
        if (typeof wrapper == 'undefined')
            var wrapper = esObject.parent();
        // The proxy endpoint returns the snippet as a JSON-encoded string; dataType 'json' stops jQuery
        // from guessing the type (and e.g. evaluating a script response).
        jquery.ajax({url: url, dataType: 'json', success: function (data) {
            if (typeof data !== 'string')
                return;
            wrapper.html('').append(data).css({display: 'none', height: 'auto', width: 'auto'}).fadeIn('slow', 'linear');
            if (data.toLowerCase().indexOf('data-view="lock"') >= 0)
                setTimeout(function () {
                    renderEsObject(esObject, wrapper);
                }, 1111);
        }});
        esObject.removeAttr("data-type");
    }

    jquery(window).scroll(function () {
        jquery("div[data-type='esObject']:near-viewport(400)").each(function () {
            renderEsObject(jquery(this));
        })
    });

    jquery(document).ready(function() {

        jquery("div[data-type='esObject']:near-viewport(400)").each(function () {
            renderEsObject(jquery(this));
        })

        jquery("body").click(function (e) {

            if (jquery(e.target).closest(".edusharing_metadata").length) {
                //clicked inside ".edusharing_metadata" - do nothing
            } else if (jquery(e.target).closest(".edusharing_metadata_toggle_button").length) {
                jquery(".edusharing_metadata").fadeOut('fast');
                toggle_button = jquery(e.target);
                metadata = toggle_button.parent().find(".edusharing_metadata");
                if (metadata.hasClass('open')) {
                    metadata.toggleClass('open');
                    metadata.fadeOut('fast');
                } else {
                    jquery(".edusharing_metadata").removeClass('open');
                    metadata.toggleClass('open');
                    metadata.fadeIn('fast');
                }
            } else {
                jquery(".edusharing_metadata").fadeOut('fast');
                jquery(".edusharing_metadata").removeClass('open');
            }
        })
    });

    })( jQuery );
