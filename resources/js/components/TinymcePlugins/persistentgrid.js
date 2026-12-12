/* global tinymce */
tinymce.PluginManager.add('persistentgrid', function(editor) {

    const GRID_ATTR = 'data-tmce-grid';
    const ITEM_ATTR = 'data-tmce-grid-item';

    /* -----------------------------
     U til*ities
     ----------------------------- */
    const getWrapper = node => {
        while(node && node !== editor.getBody()){
            if(node.hasAttribute && node.hasAttribute(GRID_ATTR)) return node;
            node = node.parentNode;
        }
        return null;
    };

    const getGrid = wrapper => wrapper ? wrapper.querySelector(':scope > div') : null;

    const createCell = (bg='', borderColor='#ddd', borderWidth='1px', padding='1rem', content='<p>Column</p>') => {
        const cell = editor.dom.create('div', {
            [ITEM_ATTR]: 'true',
            style: `background:${bg}; border:${borderWidth} solid ${borderColor}; padding:${padding};`
        });
        cell.innerHTML = content;
        return cell;
    };

    const cellsOf = grid => Array.from(grid.querySelectorAll(`:scope > [${ITEM_ATTR}]`));

    // The widths the columns were dragged to, as shares of the row: '1.2,0.8,1'. None while they are all alike.
    const getWidths = wrapper => {
        const list = (wrapper.dataset.widths || '').split(',').map(parseFloat).filter(n => n > 0);
        return list.length ? list : null;
    };

    // Equal columns that wrap when they get narrow, until a column is dragged: then one track for each cell, as wide as
    // it was dragged to. Wrapping is given up for that, as a grid cannot both wrap and have columns of its own widths.
    const gridTemplate = (minWidth, widths, count) => widths
        ? Array.from({ length: count }, (_, i) => `minmax(0, ${widths[i] || 1}fr)`).join(' ')
        : `repeat(auto-fit, minmax(${minWidth}px, 1fr))`;

    const templateFor = (wrapper, grid) => gridTemplate(parseInt(wrapper.dataset.minwidth), getWidths(wrapper), cellsOf(grid).length);

    // widths: a list of shares, or null to go back to equal columns
    const setWidths = (wrapper, widths) => {
        if(widths && widths.length){
            wrapper.dataset.widths = widths.map(n => Math.round(n * 1000) / 1000).join(',');
        } else {
            delete wrapper.dataset.widths;
        }
        const grid = getGrid(wrapper);
        grid.style.gridTemplateColumns = templateFor(wrapper, grid);
    };

    const applyGridStyles = (grid, minWidth, gap, padding='0', template=null) => {
        grid.style.display = 'grid';
        grid.style.gridTemplateColumns = template || `repeat(auto-fit, minmax(${minWidth}px, 1fr))`;
        grid.style.gap = gap + 'px';
        grid.style.padding = padding;
    };

    const updateGridFromModal = (wrapper, data) => {
        const cols = parseInt(data.columns),
                          minWidth = parseInt(data.minWidth),
                          gap = parseInt(data.gap);

                          const grid = getGrid(wrapper);

                          // Store settings in dataset
                          wrapper.dataset.columns = cols;
                          wrapper.dataset.minwidth = minWidth;
                          wrapper.dataset.gap = gap;
                          wrapper.dataset.containerbg = data.containerBg || '';
                          wrapper.dataset.cellbg = data.cellBg || '';
                          wrapper.dataset.align = data.align || 'left';
                          wrapper.dataset.gridPadding = data.gridPadding || '0';
                          wrapper.dataset.cellPadding = data.cellPadding || '1rem';
                          wrapper.dataset.cellBorderColor = data.cellBorderColor || '#ddd';
                          wrapper.dataset.cellBorderWidth = data.cellBorderWidth || '1px';

                          // Apply styles
                          wrapper.style.background = wrapper.dataset.containerbg;
                          wrapper.style.textAlign = wrapper.dataset.align==='center'?'center':wrapper.dataset.align==='right'?'right':'left';

                          applyGridStyles(grid, minWidth, gap, wrapper.dataset.gridPadding, templateFor(wrapper, grid));

                          grid.querySelectorAll(`[${ITEM_ATTR}]`).forEach(cell=>{
                              cell.style.background = wrapper.dataset.cellbg;
                              cell.style.padding = wrapper.dataset.cellPadding;
                              cell.style.borderColor = wrapper.dataset.cellBorderColor;
                              cell.style.borderWidth = wrapper.dataset.cellBorderWidth;
                              cell.style.borderStyle = 'solid';
                              cell.style.textAlign = wrapper.dataset.align==='center'?'center':wrapper.dataset.align==='right'?'right':'left';
                          });

                          editor.undoManager.add();
                          editor.nodeChanged();
    };

    /* -----------------------------
     M oda*l
     ----------------------------- */
    const intOr = (value, fallback, min=1, max=100) => {
        const n = parseInt(value);
        return isNaN(n) ? fallback : Math.min(max, Math.max(min, n));
    };

    // What the grid would look like with the settings in the dialog, as a page of its own. It is built from the
    // editor's own document, so that the values are put in as styles and are not read as markup.
    const buildPreview = data => {
        const align = ['center','right'].includes(data.align) ? data.align : 'left';
        const wrapper = editor.dom.create('div');
        wrapper.style.background = data.containerBg || '';
        wrapper.style.textAlign = align;

        const grid = editor.dom.create('div');
        applyGridStyles(grid, intOr(data.minWidth, 250, 1, 2000), intOr(data.gap, 16, 0, 200), data.gridPadding || '0');

        for(let i=0;i<intOr(data.columns, 3, 1, 12);i++){
            const cell = createCell(data.cellBg || '', data.cellBorderColor || '#ddd', data.cellBorderWidth || '1px', data.cellPadding || '1rem', '<p>Column ' + (i+1) + '</p>');
            // Set one at a time, as restoreGrids does: the shorthand in createCell does not survive being built
            cell.style.background = data.cellBg || '';
            cell.style.padding = data.cellPadding || '1rem';
            cell.style.borderColor = data.cellBorderColor || '#ddd';
            cell.style.borderWidth = data.cellBorderWidth || '1px';
            cell.style.borderStyle = 'solid';
            cell.style.textAlign = align;
            grid.appendChild(cell);
        }
        wrapper.appendChild(grid);

        const doc = editor.getDoc();
        const head = [].concat(editor.options.get('content_css') || []).filter(url => typeof url === 'string').map(url => {
            const link = doc.createElement('link');
            link.rel = 'stylesheet';
            link.href = url;
            return link.outerHTML;
        }).join('');

        // The grid is laid out as wide as the editor is, and shrunk to fit the window, so that it wraps where it would
        const width = Math.max(320, editor.getBody().clientWidth || 0);

        return '<!doctype html><html><head><meta charset="utf-8">' + head +
            '<style>html,body{margin:0;background:#f3f4f6}body{padding:8px}#stage{width:' + width + 'px;max-width:none;background:#fff}</style>' +
            '</head><body><div id="stage">' + wrapper.outerHTML + '</div><script>' +
            '(function(){var s=document.getElementById("stage");function fit(){' +
            's.style.zoom=Math.min(1,(document.documentElement.clientWidth-16)/' + width + ');' +
            'if(window.frameElement){window.frameElement.style.height=Math.min(Math.max(document.documentElement.scrollHeight,80),360)+"px";}}' +
            'fit();addEventListener("load",fit);addEventListener("resize",fit);})();' +
            '</script></body></html>';
    };

    const heading = text => ({ type:'htmlpanel', html:'<div style="font-weight:600;margin:4px 0 2px">' + text + '</div>' });

    const openDialog = (wrapper=null) => {
        const initial = wrapper ? {
            columns: wrapper.dataset.columns || '3',
            minWidth: wrapper.dataset.minwidth || '250',
            gap: wrapper.dataset.gap || '16',
            containerBg: wrapper.dataset.containerbg || '',
            cellBg: wrapper.dataset.cellbg || '',
            align: wrapper.dataset.align || 'left',
            gridPadding: wrapper.dataset.gridPadding || '0',
            cellPadding: wrapper.dataset.cellPadding || '1rem',
            cellBorderColor: wrapper.dataset.cellBorderColor || '#ddd',
            cellBorderWidth: wrapper.dataset.cellBorderWidth || '1px'
        } : {
            columns:'3', minWidth:'250', gap:'16', containerBg:'', cellBg:'',
            align:'left', gridPadding:'0', cellPadding:'1rem', cellBorderColor:'#ddd', cellBorderWidth:'1px'
        };

        let timer = null;

        editor.windowManager.open({
            title: wrapper ? 'Edit Grid' : 'Insert Grid',
            size: 'medium',
            body: {
                type:'panel',
                items:[
                    {
                        type:'grid', columns:2,
                        items:[
                            {
                                type:'panel',
                                items:[
                                    heading('Layout'),
                                    { type:'input', name:'columns', label:'Columns' },
                                    { type:'input', name:'minWidth', label:'Min cell width (px)' },
                                    { type:'input', name:'gap', label:'Gap (px)' },
                                    { type:'input', name:'gridPadding', label:'Grid padding', placeholder:'0' },
                                    {
                                        type:'selectbox', name:'align', label:'Alignment',
                                        items:[
                                            { text:'Left', value:'left' },
                                            { text:'Center', value:'center' },
                                            { text:'Right', value:'right' }
                                        ]
                                    }
                                ]
                            },
                            {
                                type:'panel',
                                items:[
                                    heading('Cells'),
                                    { type:'input', name:'cellPadding', label:'Cell padding (px/rem)', placeholder:'1rem' },
                                    { type:'input', name:'cellBorderWidth', label:'Border width', placeholder:'1px' },
                                    { type:'colorinput', name:'cellBorderColor', label:'Border color' },
                                    { type:'colorinput', name:'cellBg', label:'Cell background' },
                                    { type:'colorinput', name:'containerBg', label:'Grid background' }
                                ]
                            }
                        ]
                    },
                    heading('Preview'),
                    { type:'iframe', name:'preview' }
                ]
            },
            initialData: { ...initial, preview: buildPreview(initial) },
            onChange: (api, details) => {
                if(details.name === 'preview') return;
                clearTimeout(timer);
                timer = setTimeout(() => api.setData({ preview: buildPreview(api.getData()) }), 150);
            },
            onClose: () => clearTimeout(timer),
            buttons:[{type:'cancel', text:'Cancel'}, {type:'submit', text:wrapper?'Update':'Insert', primary:true}],
            onSubmit: api=>{
                const data = api.getData();
                if(wrapper){
                    updateGridFromModal(wrapper, data);
                } else {
                    const newWrapper = editor.dom.create('div');
                    newWrapper.setAttribute(GRID_ATTR,'true');
                    newWrapper.dataset.columns = data.columns;
                    newWrapper.dataset.minwidth = data.minWidth;
                    newWrapper.dataset.gap = data.gap;
                    newWrapper.dataset.containerbg = data.containerBg;
                    newWrapper.dataset.cellbg = data.cellBg;
                    newWrapper.dataset.align = data.align;
                    newWrapper.dataset.gridPadding = data.gridPadding;
                    newWrapper.dataset.cellPadding = data.cellPadding;
                    newWrapper.dataset.cellBorderColor = data.cellBorderColor;
                    newWrapper.dataset.cellBorderWidth = data.cellBorderWidth;

                    const grid = editor.dom.create('div');
                    applyGridStyles(grid, parseInt(data.minWidth), parseInt(data.gap), data.gridPadding);

                    for(let i=0;i<parseInt(data.columns);i++){
                        grid.appendChild(createCell(data.cellBg, data.cellBorderColor, data.cellBorderWidth, data.cellPadding));
                    }

                    newWrapper.appendChild(grid);
                    editor.insertContent('<p><br></p>' + newWrapper.outerHTML + '<p><br></p>');
                }
                api.close();
            }
        });
    };

    editor.on('SetContent', () => {
        const body = editor.getBody();
        const first = body.firstChild;
        const last = body.lastChild;
        if(first && first.getAttribute && !first.tagName.match(/P/i)) {
            body.insertBefore(editor.dom.create('p', {}, '<br>'), first);
        }
        if(last && last.getAttribute && !last.tagName.match(/P/i)) {
            body.appendChild(editor.dom.create('p', {}, '<br>'));
        }
    });

    /* -----------------------------
     C ont*ext menu
     ----------------------------- */
    editor.ui.registry.addMenuItem('grid_edit',{text:'Edit Grid', onAction:()=>{ const w=getWrapper(editor.selection.getNode()); if(w) openDialog(w); }});
    editor.ui.registry.addMenuItem('grid_add',{text:'Add Column', onAction:()=>{
        const w=getWrapper(editor.selection.getNode()); if(!w) return;
        const g=getGrid(w);
        g.appendChild(createCell(w.dataset.cellbg, w.dataset.cellBorderColor, w.dataset.cellBorderWidth, w.dataset.cellPadding));
        const widths=getWidths(w); if(widths){ while(widths.length < cellsOf(g).length) widths.push(1); setWidths(w, widths); }
        editor.undoManager.add();
    }});
    editor.ui.registry.addMenuItem('grid_remove',{text:'Remove Column', onAction:()=>{
        const c=editor.dom.getParent(editor.selection.getNode(), `[${ITEM_ATTR}]`); if(!c) return;
        const w=getWrapper(c), widths=w && getWidths(w);
        if(widths) widths.splice(cellsOf(getGrid(w)).indexOf(c), 1);
        editor.dom.remove(c);
        if(w) setWidths(w, widths);
        editor.undoManager.add();
    }});
    editor.ui.registry.addMenuItem('grid_delete',{text:'Remove Grid', onAction:()=>{
        const w=getWrapper(editor.selection.getNode()); if(!w) return;
        editor.dom.remove(w);
        editor.undoManager.add();
        editor.nodeChanged();
    }});
    editor.ui.registry.addMenuItem('grid_reset_widths',{text:'Reset Column Widths', onAction:()=>{ const w=getWrapper(editor.selection.getNode()); if(w){ setWidths(w, null); editor.undoManager.add(); editor.nodeChanged(); } }});
    editor.ui.registry.addContextMenu('persistentgrid',{update:e=>{ const w=getWrapper(e); return w ? 'grid_edit grid_add grid_remove grid_delete' + (w.dataset.widths ? ' grid_reset_widths' : '') : ''; }});
    editor.ui.registry.addButton('persistentgrid',{icon:'table', tooltip:'Insert Grid', onAction:()=>openDialog()});

    /* -----------------------------
     D rag*ging the columns
     ----------------------------- */
    const HANDLE = 6;      // how far from the middle of a gap the pointer can be and still take it
    const MIN_CELL = 48;   // how narrow a column can be dragged
    const DRAGGING = 'tmce-col-resize';
    let drag = null;

    // The gap between two cells that the pointer is on, if the cells of its grid are all in one row. A grid that has
    // wrapped is changed with its minimum cell width: dragging it would put all of its columns in one row.
    const findBoundary = e => {
        const wrapper = getWrapper(e.target);
        if(!wrapper) return null;
        const grid = getGrid(wrapper), cells = cellsOf(grid);
        if(cells.length < 2) return null;
        const rects = cells.map(cell => cell.getBoundingClientRect());
        if(rects.some(rect => Math.abs(rect.top - rects[0].top) > 1)) return null;

        for(let i=0;i<rects.length-1;i++){
            const a = rects[i], b = rects[i+1];
            const reach = Math.max(HANDLE, (b.left - a.right) / 2);
            const onGap = Math.abs(e.clientX - (a.right + b.left) / 2) <= reach;
            const inRow = e.clientY >= Math.min(a.top, b.top) && e.clientY <= Math.max(a.bottom, b.bottom);
            if(onGap && inRow) return { wrapper, index: i, widths: rects.map(rect => rect.width) };
        }
        return null;
    };

    const dragTo = e => {
        const { wrapper, index, widths, startX } = drag;
        const pair = widths[index] + widths[index+1];
        const left = Math.min(pair - MIN_CELL, Math.max(MIN_CELL, widths[index] + e.clientX - startX));
        const next = widths.slice();
        next[index] = left;
        next[index+1] = pair - left;
        const total = next.reduce((sum, n) => sum + n, 0);
        setWidths(wrapper, next.map(n => n / total * next.length));
    };

    const endDrag = () => {
        if(!drag) return;
        drag = null;
        editor.getBody().classList.remove(DRAGGING);
        editor.undoManager.add();
        editor.nodeChanged();
    };

    editor.on('init', () => {
        editor.dom.addStyle(`.${DRAGGING}, .${DRAGGING} * { cursor: col-resize !important; user-select: none; }`);
        // A drag that ends outside the editor is only seen by the page around it
        document.addEventListener('mouseup', endDrag);
    });
    editor.on('remove', () => document.removeEventListener('mouseup', endDrag));

    editor.on('mousemove', e => {
        if(drag){
            if(e.buttons === 0) return endDrag();
            return dragTo(e);
        }
        if(editor.mode.isReadOnly()) return;
        editor.getBody().classList.toggle(DRAGGING, !!findBoundary(e));
    });

    editor.on('mousedown', e => {
        if(e.button !== 0 || editor.mode.isReadOnly()) return;
        const boundary = findBoundary(e);
        if(!boundary) return;
        e.preventDefault();
        drag = { ...boundary, startX: e.clientX };
        editor.getBody().classList.add(DRAGGING);
    });

    editor.on('mouseup', endDrag);
    editor.on('mouseleave', () => { if(!drag) editor.getBody().classList.remove(DRAGGING); });


    /* -----------------------------
     R est*ore grids on reload
     ----------------------------- */
    const restoreGrids = () => {
        editor.getBody().querySelectorAll(`[${GRID_ATTR}]`).forEach(wrapper=>{
            const grid = getGrid(wrapper);
            applyGridStyles(grid, parseInt(wrapper.dataset.minwidth), parseInt(wrapper.dataset.gap), wrapper.dataset.gridPadding, templateFor(wrapper, grid));
            wrapper.style.background = wrapper.dataset.containerbg;
            grid.querySelectorAll(`[${ITEM_ATTR}]`).forEach(cell=>{
                cell.style.background = wrapper.dataset.cellbg;
                cell.style.padding = wrapper.dataset.cellPadding;
                cell.style.borderColor = wrapper.dataset.cellBorderColor;
                cell.style.borderWidth = wrapper.dataset.cellBorderWidth;
                cell.style.borderStyle = 'solid';
                cell.style.textAlign = wrapper.dataset.align==='center'?'center':wrapper.dataset.align==='right'?'right':'left';
            });
        });
    };
    editor.on('SetContent', restoreGrids);
    editor.on('NodeChange', restoreGrids);

    /* -----------------------------
     P ers*ist styles for export
     ----------------------------- */
    editor.on('GetContent', e=>{
        const temp = document.createElement('div');
        temp.appendChild(editor.dom.createFragment(e.content));

        temp.querySelectorAll(`[${GRID_ATTR}]`).forEach(wrapper=>{
            const grid = getGrid(wrapper);
            if(grid){
                grid.style.gridTemplateColumns = templateFor(wrapper, grid);
                grid.style.gap = wrapper.dataset.gap+'px';
                grid.style.padding = wrapper.dataset.gridPadding;
            }
            wrapper.style.background = wrapper.dataset.containerbg;
            wrapper.querySelectorAll(`[${ITEM_ATTR}]`).forEach(cell=>{
                cell.style.background = wrapper.dataset.cellbg;
                cell.style.padding = wrapper.dataset.cellPadding;
                cell.style.borderColor = wrapper.dataset.cellBorderColor;
                cell.style.borderWidth = wrapper.dataset.cellBorderWidth;
                cell.style.borderStyle = 'solid';
                cell.style.textAlign = wrapper.dataset.align==='center'?'center':wrapper.dataset.align==='right'?'right':'left';
            });
        });

        e.content = temp.innerHTML;
    });

});
