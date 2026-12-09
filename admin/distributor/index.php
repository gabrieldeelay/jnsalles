<?php

require_once dirname(__DIR__, 2) . '/class/Distributor.php';

Distributor::ensureSchema($conn);
$campaigns = [];
$campaignResult = $conn->query('SELECT id, name, price, qty_select_1, qty_select_2, qty_select_3, qty_select_4, qty_select_5, qty_select_6 FROM product_list WHERE delete_flag = 0 AND status <> 3 ORDER BY id DESC');
while ($campaignResult && ($campaign = $campaignResult->fetch_assoc())) {
    $campaigns[] = $campaign;
}
$customers = [];
$customerResult = $conn->query('SELECT id, firstname, lastname, phone FROM customer_list ORDER BY firstname ASC, lastname ASC, id DESC');
while ($customerResult && ($customer = $customerResult->fetch_assoc())) {
    $customers[] = $customer;
}
$activeGateway = payment_active_provider();
$gatewayDefinitions = payment_provider_definitions();
$activeGatewayLabel = $activeGateway && isset($gatewayDefinitions[$activeGateway])
    ? $gatewayDefinitions[$activeGateway]['label']
    : 'Nenhum gateway único ativo';
?>

<style>
.distributor-shell{max-width:1180px;padding-bottom:52px}.distributor-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin:28px 0 20px}.distributor-eyebrow{margin:0 0 5px;color:#a78bfa;font-size:11px;font-weight:800;letter-spacing:.13em;text-transform:uppercase}.distributor-heading h2{margin:0;color:#f8fafc;font-size:28px;font-weight:800;letter-spacing:-.04em}.distributor-heading p{max-width:650px;margin:7px 0 0;color:#94a3b8;font-size:13px;line-height:1.55}.distributor-grid{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(360px,.95fr);gap:18px}.distributor-card{border:1px solid #2d3748;border-radius:17px;background:linear-gradient(145deg,rgba(30,41,59,.72),rgba(17,24,39,.97));box-shadow:0 20px 55px rgba(0,0,0,.2);overflow:hidden}.distributor-card-head{padding:20px 22px;border-bottom:1px solid #2d3748}.distributor-card-head h3{margin:0;color:#f8fafc;font-size:16px}.distributor-card-head p{margin:5px 0 0;color:#94a3b8;font-size:11px;line-height:1.45}.distributor-card-body{padding:20px 22px}.distributor-field{margin-bottom:15px}.distributor-field label{display:block;margin-bottom:7px;color:#cbd5e1;font-size:12px;font-weight:750}.distributor-field select,.distributor-field input,.distributor-field textarea{width:100%;min-height:44px;padding:0 12px;border:1px solid #3f4d63!important;border-radius:10px!important;background:#111827!important;color:#f8fafc!important;font-size:13px!important;box-shadow:none!important}.distributor-field textarea{min-height:88px;padding-top:11px;resize:vertical}.distributor-field select:focus,.distributor-field input:focus,.distributor-field textarea:focus{border-color:#8b5cf6!important;box-shadow:0 0 0 3px rgba(139,92,246,.15)!important}.distributor-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}.distributor-presets{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}.distributor-preset{padding:8px 10px;border:1px solid #4c3b79;border-radius:9px;background:rgba(109,40,217,.16);color:#ddd6fe;font-size:11px;font-weight:750;cursor:pointer}.distributor-preset:hover,.distributor-preset.is-selected{border-color:#a78bfa;background:rgba(124,58,237,.35);color:#fff}.distributor-hint{display:block;margin-top:6px;color:#7f8da3;font-size:11px;line-height:1.4}.distributor-actions{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:18px}.distributor-button{min-height:43px;padding:0 15px;border:0;border-radius:10px;background:linear-gradient(135deg,#8b5cf6,#7c3aed);color:#fff;font-size:12px;font-weight:800;box-shadow:0 9px 22px rgba(124,58,237,.22);cursor:pointer}.distributor-button.secondary{border:1px solid #45536a;background:#182131;color:#e2e8f0;box-shadow:none}.distributor-button:disabled{cursor:wait;opacity:.58}.distributor-total{padding:12px 14px;border:1px solid rgba(16,185,129,.3);border-radius:10px;background:rgba(6,78,59,.25);color:#a7f3d0;font-size:12px}.distributor-message{display:none;margin-top:14px;padding:11px 13px;border-radius:9px;font-size:12px;line-height:1.45}.distributor-message.error{display:block;border:1px solid rgba(248,113,113,.38);background:rgba(127,29,29,.42);color:#fee2e2}.distributor-message.success{display:block;border:1px solid rgba(16,185,129,.38);background:rgba(6,78,59,.46);color:#d1fae5}.distributor-specific{display:none}.distributor-specific.visible{display:block}.pix-slots{min-height:340px}.pix-empty{display:grid;min-height:300px;place-items:center;padding:30px;text-align:center;color:#8090a8;font-size:12px;line-height:1.6}.pix-card{padding:17px;border:1px solid #36445a;border-radius:13px;background:#0e1624}.pix-card-top{display:flex;justify-content:space-between;gap:12px}.pix-card-top strong{color:#f8fafc;font-size:14px}.pix-card-top span{padding:5px 8px;border-radius:999px;background:rgba(245,158,11,.14);color:#fbbf24;font-size:10px;font-weight:800;text-transform:uppercase}.pix-card-top span.paid{background:rgba(16,185,129,.15);color:#6ee7b7}.pix-meta{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin:15px 0}.pix-meta div{padding:9px;border-radius:9px;background:#151f2f}.pix-meta small{display:block;color:#8090a8;font-size:10px}.pix-meta b{display:block;margin-top:3px;color:#e2e8f0;font-size:12px;overflow-wrap:anywhere}.pix-code{width:100%;min-height:92px;padding:10px;border:1px solid #344256;border-radius:9px;background:#080f1b;color:#c4b5fd;font-family:monospace;font-size:10px;line-height:1.5;resize:none}.pix-copy{margin-top:9px;width:100%}.pix-nav{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:14px}.pix-nav button{min-height:37px;padding:0 12px;border:1px solid #45536a;border-radius:9px;background:#182131;color:#e2e8f0;font-size:11px;font-weight:750}.pix-nav button:disabled{cursor:not-allowed;opacity:.4}.pix-index{color:#94a3b8;font-size:11px}.distributor-note{margin-top:17px;padding:12px 14px;border:1px solid #334155;border-radius:10px;background:rgba(15,23,42,.65);color:#94a3b8;font-size:11px;line-height:1.55}@media(max-width:900px){.distributor-grid{grid-template-columns:1fr}.distributor-heading{align-items:flex-start;flex-direction:column}}@media(max-width:620px){.distributor-row{grid-template-columns:1fr}.distributor-actions{align-items:stretch;flex-direction:column}.distributor-button{width:100%}}
</style>

<main class="h-full overflow-y-auto">
    <div class="container px-6 mx-auto distributor-shell">
        <header class="distributor-heading">
            <div>
                <p class="distributor-eyebrow">Operação administrativa</p>
                <h2>Distribuidor</h2>
                <p>Gere PIX rápidos para uma campanha, acompanhe até 30 cobranças simultâneas e distribua cotas aleatórias ou específicas para clientes.</p>
            </div>
        </header>

        <div class="distributor-grid">
            <section class="distributor-card">
                <div class="distributor-card-head"><h3>Gerar PIX instantâneo</h3><p>Gateway ativo: <strong><?= htmlspecialchars($activeGatewayLabel, ENT_QUOTES, 'UTF-8') ?></strong>. O PIX e as cotas reservadas expiram cinco minutos depois da geração.</p></div>
                <div class="distributor-card-body">
                    <form id="distributor-pix-form" autocomplete="off">
                        <div class="distributor-field"><label for="pix-product">Campanha</label><select id="pix-product" name="product_id" required><option value="">Selecione uma campanha</option><?php foreach ($campaigns as $campaign): ?><option value="<?= (int) $campaign['id'] ?>" data-price="<?= htmlspecialchars((string) $campaign['price'], ENT_QUOTES, 'UTF-8') ?>" data-presets="<?= htmlspecialchars(json_encode([(int) $campaign['qty_select_1'], (int) $campaign['qty_select_2'], (int) $campaign['qty_select_3'], (int) $campaign['qty_select_4'], (int) $campaign['qty_select_5'], (int) $campaign['qty_select_6']]), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $campaign['name'], ENT_QUOTES, 'UTF-8') ?> — R$ <?= number_format((float) $campaign['price'], 2, ',', '.') ?></option><?php endforeach; ?></select></div>
                        <div class="distributor-field"><label for="pix-customer">Cliente</label><select id="pix-customer" name="customer_id" required><option value="">Selecione um cliente</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"><?= htmlspecialchars(trim($customer['firstname'] . ' ' . $customer['lastname']), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $customer['phone'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                        <div class="distributor-row"><div class="distributor-field"><label for="pix-quantity">Quantidade de cotas</label><input id="pix-quantity" name="quantity" type="number" min="1" max="50000" value="1" required><span class="distributor-hint">Escolha um valor pré-definido ou informe outra quantidade.</span><div class="distributor-presets" id="pix-presets"></div></div><div class="distributor-field"><label for="pix-mode">Distribuição</label><select id="pix-mode" name="allocation_mode"><option value="random">Cotas aleatórias</option><option value="specific">Cotas específicas</option></select><span class="distributor-hint">As cotas ficam reservadas junto do PIX.</span></div></div>
                        <div class="distributor-field distributor-specific" id="pix-specific-wrap"><label for="pix-numbers">Cotas específicas</label><textarea id="pix-numbers" name="numbers" placeholder="Ex.: 001, 025, 777"></textarea><span class="distributor-hint">Separe por vírgula, espaço ou ponto e vírgula.</span></div>
                        <div class="distributor-total">Total do PIX: <strong id="pix-total">R$ 0,00</strong></div>
                        <div class="distributor-actions"><span class="distributor-hint">Limite: 30 PIX ativos por vez.</span><button class="distributor-button" id="generate-pix" type="submit">Gerar PIX</button></div>
                        <div class="distributor-message" id="pix-message" role="status" aria-live="polite"></div>
                    </form>
                </div>
            </section>

            <section class="distributor-card">
                <div class="distributor-card-head"><h3>PIX gerados</h3><p>Use os botões para retroceder ou avançar entre as cobranças abertas.</p></div>
                <div class="distributor-card-body">
                    <div class="pix-slots" id="pix-slots"><div class="pix-empty">Carregando PIX ativos...</div></div>
                    <div class="pix-nav"><button type="button" id="pix-prev">← Retroceder</button><span class="pix-index" id="pix-index">0 de 0</span><button type="button" id="pix-next">Avançar →</button></div>
                </div>
            </section>
        </div>

        <section class="distributor-card" style="margin-top:18px">
            <div class="distributor-card-head"><h3>Distribuir cotas para um cliente</h3><p>Esta ação registra uma distribuição administrativa aprovada, sem criar uma nova cobrança PIX.</p></div>
            <div class="distributor-card-body">
                <form id="distributor-quota-form" autocomplete="off">
                    <div class="distributor-row"><div class="distributor-field"><label for="quota-product">Campanha</label><select id="quota-product" name="product_id" required><option value="">Selecione uma campanha</option><?php foreach ($campaigns as $campaign): ?><option value="<?= (int) $campaign['id'] ?>"><?= htmlspecialchars((string) $campaign['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div><div class="distributor-field"><label for="quota-customer">Cliente</label><select id="quota-customer" name="customer_id" required><option value="">Selecione um cliente</option><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"><?= htmlspecialchars(trim($customer['firstname'] . ' ' . $customer['lastname']), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $customer['phone'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div></div>
                    <div class="distributor-row"><div class="distributor-field"><label for="quota-mode">Tipo de cota</label><select id="quota-mode" name="allocation_mode"><option value="random">Aleatórias</option><option value="specific">Específicas</option></select></div><div class="distributor-field"><label for="quota-quantity">Quantidade</label><input id="quota-quantity" name="quantity" type="number" min="1" max="50000" value="1" required></div></div>
                    <div class="distributor-field distributor-specific" id="quota-specific-wrap"><label for="quota-numbers">Cotas específicas</label><textarea id="quota-numbers" name="numbers" placeholder="Ex.: 001, 025, 777"></textarea></div>
                    <div class="distributor-actions"><span class="distributor-hint">Cotas aleatórias são escolhidas somente entre números livres.</span><button class="distributor-button" id="assign-quotas" type="submit">Dar cotas ao cliente</button></div>
                    <div class="distributor-message" id="quota-message" role="status" aria-live="polite"></div>
                </form>
                <div class="distributor-note">As distribuições ficam registradas em um pedido administrativo com origem “Distribuidor”, mantendo o histórico de cliente, campanha e cotas.</div>
            </div>
        </section>
    </div>
</main>

<script>
(function($){
    var api = _base_url_ + 'class/Distributor.php?action=';
    var pixSlots = [];
    var pixIndex = 0;
    var timer;
    var money = new Intl.NumberFormat('pt-BR', {style:'currency', currency:'BRL'});
    function message(target, type, text){ var el=$(target); el.attr('class','distributor-message ' + type).text(text).show(); }
    function selectedPixOption(){ return $('#pix-product option:selected'); }
    function updatePixTotal(){
        var price=parseFloat(selectedPixOption().data('price'))||0;
        var quantity=parseInt($('#pix-quantity').val(),10)||0;
        $('#pix-total').text(money.format(price*quantity));
    }
    function toggleSpecific(mode, prefix){ $('#' + prefix + '-specific-wrap').toggleClass('visible', mode === 'specific'); }
    function renderPresets(){
        var values=[]; try { values=JSON.parse(selectedPixOption().attr('data-presets')||'[]'); } catch (ignored) {}
        var price=parseFloat(selectedPixOption().data('price'))||0;
        var holder=$('#pix-presets').empty();
        values.filter(function(value,index){ return value>0 && values.indexOf(value)===index; }).forEach(function(value){ $('<button type="button" class="distributor-preset">').text(value+' cotas · '+money.format(price*value)).data('quantity',value).appendTo(holder); });
    }
    function renderPix(){
        var holder=$('#pix-slots').empty();
        if(!pixSlots.length){ holder.html('<div class="pix-empty">Nenhum PIX ativo. Os PIX gerados aparecerão aqui por cinco minutos.</div>'); $('#pix-index').text('0 de 0'); $('#pix-prev,#pix-next').prop('disabled',true); return; }
        pixIndex=Math.max(0,Math.min(pixIndex,pixSlots.length-1));
        var pix=pixSlots[pixIndex];
        var status=pix.status==='paid'?'pago':'aguardando pagamento';
        var card=$('<article class="pix-card">');
        $('<div class="pix-card-top"><strong>PIX #'+pix.order_id+'</strong><span class="'+(pix.status==='paid'?'paid':'')+'">'+status+'</span></div>').appendTo(card);
        var meta=$('<div class="pix-meta">').appendTo(card);
        [['Campanha',pix.campaign],['Cliente',pix.customer],['Valor','R$ '+pix.amount],['Cotas',pix.numbers]].forEach(function(item){ $('<div><small>'+item[0]+'</small><b></b></div>').find('b').text(item[1]).end().appendTo(meta); });
        $('<textarea readonly class="pix-code">').val(pix.pix_code).appendTo(card);
        $('<button type="button" class="distributor-button secondary pix-copy">Copiar código PIX</button>').data('code',pix.pix_code).appendTo(card);
        holder.append(card); $('#pix-index').text((pixIndex+1)+' de '+pixSlots.length); $('#pix-prev').prop('disabled',pixIndex<=0); $('#pix-next').prop('disabled',pixIndex>=pixSlots.length-1);
    }
    function loadPix(){
        $.getJSON(api+'list_pix').done(function(response){ if(response.status==='success'){ pixSlots=response.pix||[]; renderPix(); } }).fail(function(){ $('#pix-slots').html('<div class="pix-empty">Não foi possível consultar os PIX ativos.</div>'); });
    }
    function tick(){
        var changed=false; pixSlots=pixSlots.filter(function(item){ item.remaining_seconds=Math.max(0,(item.remaining_seconds||0)-1); if(item.remaining_seconds===0){ changed=true; return false; } return true; });
        if(changed) renderPix();
    }
    $('#pix-product').on('change',function(){ renderPresets(); updatePixTotal(); });
    $('#pix-quantity').on('input',updatePixTotal);
    $('#pix-mode').on('change',function(){ toggleSpecific(this.value,'pix'); });
    $('#quota-mode').on('change',function(){ toggleSpecific(this.value,'quota'); });
    $('#pix-presets').on('click','.distributor-preset',function(){ $('.distributor-preset').removeClass('is-selected'); $(this).addClass('is-selected'); $('#pix-quantity').val($(this).data('quantity')).trigger('input'); });
    $('#pix-prev').on('click',function(){ if(pixIndex>0){ pixIndex--; renderPix(); } });
    $('#pix-next').on('click',function(){ if(pixIndex<pixSlots.length-1){ pixIndex++; renderPix(); } });
    $('#pix-slots').on('click','.pix-copy',function(){ var button=$(this), code=button.data('code')||''; navigator.clipboard.writeText(code).then(function(){ button.text('Código copiado'); setTimeout(function(){button.text('Copiar código PIX');},1400); }); });
    $('#distributor-pix-form').on('submit',function(event){
        event.preventDefault(); var button=$('#generate-pix'); button.prop('disabled',true).text('Gerando...'); $('#pix-message').hide();
        $.ajax({url:api+'generate_pix',method:'POST',data:$(this).serialize(),dataType:'json',timeout:60000}).done(function(response){ if(response.status==='success'){ pixSlots.unshift(response.pix); pixIndex=0; renderPix(); message('#pix-message','success','PIX gerado. Ele desaparecerá após cinco minutos.'); } else { message('#pix-message','error',response.msg||'Não foi possível gerar o PIX.'); } }).fail(function(xhr){ message('#pix-message','error',(xhr.responseJSON&&xhr.responseJSON.msg)||'O servidor não respondeu à geração do PIX.'); }).always(function(){button.prop('disabled',false).text('Gerar PIX');});
    });
    $('#distributor-quota-form').on('submit',function(event){
        event.preventDefault(); var button=$('#assign-quotas'); button.prop('disabled',true).text('Distribuindo...'); $('#quota-message').hide();
        $.ajax({url:api+'assign_quotas',method:'POST',data:$(this).serialize(),dataType:'json',timeout:30000}).done(function(response){ if(response.status==='success'){ message('#quota-message','success',response.msg+' Cotas: '+response.numbers.join(', ')); $('#quota-numbers').val(''); $('#quota-quantity').val(1); } else { message('#quota-message','error',response.msg||'Não foi possível distribuir as cotas.'); } }).fail(function(xhr){ message('#quota-message','error',(xhr.responseJSON&&xhr.responseJSON.msg)||'O servidor não respondeu à distribuição.'); }).always(function(){button.prop('disabled',false).text('Dar cotas ao cliente');});
    });
    renderPresets(); updatePixTotal(); toggleSpecific('random','pix'); toggleSpecific('random','quota'); loadPix(); timer=setInterval(tick,1000); setInterval(loadPix,30000);
})(jQuery);
</script>
