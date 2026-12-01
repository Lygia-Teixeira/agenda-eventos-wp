# 📅 Agenda de Eventos

![WordPress](https://img.shields.io/badge/WordPress-plugin-21759B?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-777BB4?logo=php&logoColor=white)
![Versão](https://img.shields.io/badge/vers%C3%A3o-3.8-blue)
![Licença](https://img.shields.io/badge/licen%C3%A7a-GPL--2.0--or--later-green)

Plugin WordPress para cadastrar e divulgar eventos com **agenda pública filtrável**, **painel lateral flutuante de destaques** e **personalização de cores** pelo painel. Inclui tela própria de cadastro, duplicação e repetição de eventos.

Foi criado para atender sites institucionais que precisavam publicar a agenda de eventos sem depender de plugins pesados nem editar o tema. Está em uso em ambiente de produção.

<!-- Adicione aqui prints ou um GIF:
     docs/painel-lateral.png  (aba "EVENTOS" aberta com o slider de destaques)
     docs/agenda.png          (página com o shortcode, filtros e paginação)
     docs/cadastro.png        (tela "Adicionar evento" no admin)
     docs/configuracoes.png   (configurações e paleta de cores) -->

---

## ✨ Funcionalidades

**Painel lateral (todas as páginas do site)**
- Aba fixa **"EVENTOS"** que abre um painel com até **10 eventos em destaque**
- Slider com setas, indicadores (dots), contador e **swipe** no celular
- Cada card mostra imagem, categoria, resumo, local, datas, botão **"Continuar lendo"** (modal) e link externo
- Botão **"Ver mais"** leva à página da agenda (URL configurável)

**Agenda completa — shortcode `[agenda_eventos]`**
- Lista todos os eventos publicados, ordenados pela data de início (mais recentes primeiro)
- **Filtros** no navegador: palavra-chave (ignora acentos), categoria, data inicial e data final (mostra eventos cujo período cruza o intervalo pesquisado)
- **Paginação** de 10 eventos por página, com contador de resultados e botão "Limpar filtros"
- **Status automático**: *Acontecendo*, *Evento futuro* ou *Encerrado*, pela data atual do WordPress
- Modal de detalhes, **imagem ampliável** (lightbox) e link externo / inscrição
- O atributo `quantidade` é aceito pelo shortcode, mas ainda não limita a listagem (ver [Roadmap](#️-roadmap))

**Cadastro (admin)**
- Tela própria **"Adicionar evento"** no lugar do editor padrão: título, categoria, imagem (Biblioteca de Mídia), início/encerramento com hora, local, link externo, descrição (editor visual) e destaque
- **Categorias padrão** criadas automaticamente (Exposição, Shows, Esporte, Cursos, Palestras, Festas, Cultura, Reuniões, Outros); ao escolher "Outros", é possível digitar uma categoria nova, que fica disponível nos próximos cadastros
- **Duplicar** evento (ação na listagem e botão na tela de edição)
- **Repetir evento**: semanal, mensal ou anual (até 24 cópias) ou em **datas específicas** (`DD/MM/AAAA`, `DD-MM-AAAA` ou `AAAA-MM-DD`, até 24), mantendo a duração do evento original. Trata fim de mês e 29/02 em ano não bissexto

**Personalização (Agenda de Eventos → Configurações)**
- Ligar/desligar a aba lateral
- URL do botão "Ver mais", título da agenda e texto de introdução (aceita HTML básico)
- Cabeçalho da agenda em formato **simples** ou **balão/cartão**
- **15 cores** em 4 grupos (Agenda, Eventos, Status, Botões), com seletor de cor e campo hexadecimal
- **Restaurar configurações padrão** sem apagar eventos

## 🔐 Segurança

O plugin recebe dados do painel e os imprime em todas as páginas do site, então entrada, saída e permissões são tratadas explicitamente:

| Risco | Mitigação no código |
|---|---|
| CSRF no cadastro, metabox, duplicação e reset | `wp_nonce_field` + `wp_verify_nonce` / `check_admin_referer`; duplicação com nonce por evento (`ale_duplicate_event_{ID}`); configurações via `settings_fields` |
| Gerenciamento por usuário sem permissão | `capability_type => 'ale_evento'` + `map_meta_cap`; capabilities concedidas **só ao administrador**; `current_user_can('edit_post', $id)` antes de editar/duplicar; `manage_options` nas configurações |
| Alterar outro tipo de post pelo formulário de eventos | o ID enviado precisa ser do tipo `ale_evento` (`get_post_type`) |
| XSS armazenado em título, local, categoria e descrição | entrada: `sanitize_text_field` / `wp_kses_post`; saída: `esc_html`, `esc_attr`, `wp_kses_post` |
| Links maliciosos (`javascript:` etc.) | `esc_url_raw` ao salvar, `esc_url` ao exibir |
| Imagem arbitrária | só ID de anexo (`absint`) que seja imagem (`wp_attachment_is_image`) |
| Valores inesperados em opções | whitelist para frequência de repetição e estilo do cabeçalho; `sanitize_key`; datas validadas por formato estrito |
| Injeção de CSS pelas cores | toda cor passa por `sanitize_hex_color` antes de ir para `wp_add_inline_style` |
| Criação em massa de posts | repetição limitada a 24 cópias |
| *Open redirect* | `wp_safe_redirect` |
| *Reverse tabnabbing* | links externos com `target="_blank" rel="noopener"` |
| DOM XSS no front-end | JS usa `textContent`, `<template>` clonado e atributos já escapados no PHP; sem `innerHTML` com dados |
| SQL injection | nenhuma query manual: só `WP_Query` e API de metadados (sem `$wpdb`) |
| Superfície de API | nenhum endpoint AJAX ou REST próprio |
| Acesso direto ao arquivo | `if (!defined('ABSPATH')) exit;` |

---

## 📦 Instalação

**Pelo painel**
1. Baixe o repositório como `.zip` (*Code → Download ZIP*).
2. No WordPress: **Plugins → Adicionar novo → Enviar plugin**.
3. Envie o `.zip` e clique em **Ativar**.

**Por FTP/SSH**
```bash
cd wp-content/plugins
git clone https://github.com/lygia-teixeira/agenda-eventos-wp.git
```
Depois ative o plugin em **Plugins**.

> A ativação concede as capabilities de eventos ao papel **Administrador**. Outros papéis não veem o menu.

## 🛠️ Uso

1. Crie uma página (por exemplo, `/agenda/`) com o shortcode:
   ```
   [agenda_eventos]
   ```
2. Em **Agenda de Eventos → Configurações**, informe a URL dessa página em **Página "Ver mais"** e ajuste título, texto e cores.
3. Em **Agenda de Eventos → Adicionar evento**, preencha os dados e marque **Exibir como destaque** para o evento aparecer no painel lateral.
4. (Opcional) Marque **Repetir evento** para gerar as próximas ocorrências de uma vez.

## 🗂️ Estrutura

```
agenda-eventos-wp/
├── agenda-lateral-eventos.php   # CPT, taxonomia, cadastro, repetição, shortcode, painel lateral e configurações
├── assets/
│   ├── css/front.css            # painel lateral, agenda, modais e variáveis de cor
│   └── js/front.js              # slider, modais, filtros, paginação e lightbox
├── CHANGELOG.md
└── LICENSE
```

## 🗺️ Roadmap

- [ ] Fazer o atributo `quantidade` funcionar (hoje a agenda carrega **todos** os eventos e seus modais na mesma página)
- [ ] Mover o processamento do formulário de cadastro para `load-{page}` / `admin_post_*` (hoje roda dentro do callback da página, depois da saída do cabeçalho do admin, e o redirect depende de *output buffering*)
- [ ] Revisar a checagem `publish_ale_evento` na edição: essa capability não é concedida, então a edição pode salvar o evento como *pendente*
- [ ] `wp_unslash` antes de sanitizar `$_POST`/`$_GET` (padrão WPCS)
- [ ] Registrar os metadados com `register_post_meta` (tipos, `sanitize_callback`, `auth_callback`)
- [ ] Mover CSS/JS inline do admin para arquivos enfileirados (compatível com CSP)
- [ ] Acessibilidade: `aria-labelledby="aleModalTitle"` aponta para um ID inexistente; foco preso no modal
- [ ] Internacionalização (`__()` / `esc_html__()` com o text domain já declarado)
- [ ] Rotina de desinstalação (remover opções e capabilities)

## 🧭 Contexto

Plugin criado por mim para uso em produção. Esta versão pública foi revisada e ampliada com assistência de IA (testes, documentação e reforços de segurança).

---

Desenvolvido por [Lygia Teixeira](https://github.com/lygia-teixeira) · Licença [GPL-2.0-or-later](LICENSE)
