(function(){
  if (typeof window === 'undefined') return;
  const config = window.nrFrontendConfig || {};
  const cssSupports = typeof window !== 'undefined' && window.CSS && typeof window.CSS.supports === 'function';
  const supportsClipPath = cssSupports && (window.CSS.supports('clip-path', 'inset(0 50% 0 0)') || window.CSS.supports('-webkit-clip-path', 'inset(0 50% 0 0)'));
  const supportsAspectRatio = cssSupports && window.CSS.supports('aspect-ratio', '1 / 1');
  function createEl(tag, attrs = {}, children = []) {
    const el = document.createElement(tag);
    Object.entries(attrs).forEach(([key, value]) => {
      if (value === null || value === undefined) return;
      if (key === 'class') {
        el.className = value;
      } else if (key.startsWith('data-')) {
        el.setAttribute(key, value);
      } else {
        el[key] = value;
      }
    });
    (Array.isArray(children) ? children : [children]).forEach(child => {
      if (child === null || child === undefined) return;
      if (Array.isArray(child)) {
        child.forEach(nested => nested && el.appendChild(typeof nested === 'string' ? document.createTextNode(nested) : nested));
        return;
      }
      if (typeof child === 'string') {
        el.appendChild(document.createTextNode(child));
      } else {
        el.appendChild(child);
      }
    });
    return el;
  }
  function buildField(label, children, extraClass = '') {
    const nodes = Array.isArray(children) ? children : [children];
    return createEl('div', { class: 'nr-custom-field' + (extraClass ? ' ' + extraClass : '') }, [
      createEl('label', { class: 'nr-label' }, label),
      ...nodes
    ]);
  }
  function createSpinner(){
    return createEl('span', { class: 'nr-spinner', ariaHidden: 'true' });
  }
  function createApp(container) {
    const state = {
      roomFile: null,
      roomPreview: '',
      originalRoomFile: null,
      originalRoomPreview: '',
      presets: Array.isArray(config.presets) ? config.presets : [],
      materials: Array.isArray(config.materials) ? config.materials : [],
      materialTypes: Array.isArray(config.materialTypes) ? config.materialTypes : [],
      inspiration: [],
      presetInspiration: null,
      selectedSample: null,
      loading: false,
      error: '',
      processedImage: '',
      processedUrl: '',
      sliderValue: 50,
      sliderDragActive: false,
      sliderDragPointerId: null,
      iteration: {
        stage: 'initial',
        extraPrompt: '',
        usingGeneratedAsBase: false
      },
      custom: {
        materialId: '',
        materialName: '',
        dimension: '',
        customDimension: '',
        customDimensionMode: false,
        style: '',
        prompt: '',
        scope: '',
        materialTypes: []
      },
      customIsOpen: false
    };
    const elements = {};
    elements.materialTypeInputs = [];
    let currentAspectRatio=null;
    let fallbackResizeBound=false;
    function updateFallbackHeight(){
      if(supportsAspectRatio)return;
      if(!elements.beforeAfter||!currentAspectRatio){return;}
      const width=elements.beforeAfter.clientWidth;
      if(!width)return;
      elements.beforeAfter.style.height=(width/currentAspectRatio)+'px';
    }
    function applyAspectFromImage(img){
      if(!img||!elements.beforeAfter)return;
      const naturalWidth=img.naturalWidth;
      const naturalHeight=img.naturalHeight;
      if(!naturalWidth||!naturalHeight)return;
      currentAspectRatio=naturalWidth/naturalHeight;
      const aspectValue=naturalWidth+' / '+naturalHeight;
      elements.beforeAfter.style.setProperty('--nr-aspect-ratio',aspectValue);
      if(supportsAspectRatio){
        elements.beforeAfter.style.removeProperty('height');
      }else{
        updateFallbackHeight();
      }
    }
    function resetAspectRatio(){
      currentAspectRatio=null;
      if(!elements.beforeAfter)return;
      elements.beforeAfter.style.removeProperty('--nr-aspect-ratio');
      if(!supportsAspectRatio){
        elements.beforeAfter.style.removeProperty('height');
      }
    }
    if(!supportsAspectRatio&&!fallbackResizeBound){
      fallbackResizeBound=true;
      window.addEventListener('resize',updateFallbackHeight);
    }
    function sliderHasResult(){return Boolean(state.processedImage||state.processedUrl);}
    function normalizeSliderValue(value){
      const numeric = typeof value === 'number'?value:parseFloat(value);
      if (!Number.isFinite(numeric)) return state.sliderValue;
      const clamped = Math.max(0, Math.min(100, numeric));
      return Math.round(clamped*1000)/1000;
    }
    function releaseSliderPointerCapture(pointerId,options={}){
      const wrapper = elements.beforeAfter;
      if (pointerId!==undefined&&pointerId!==null&&state.sliderDragPointerId!==null&&pointerId!==state.sliderDragPointerId){return;}
      if (wrapper&&state.sliderDragPointerId!==null&&typeof wrapper.releasePointerCapture==='function'){
        try{wrapper.releasePointerCapture(state.sliderDragPointerId);}catch(error){}
      }
      state.sliderDragPointerId=null;
      state.sliderDragActive=false;
      if(!options.skipSync){syncSliderUI();}
    }
    function syncSliderUI(options={}){
      const hasResult=Object.prototype.hasOwnProperty.call(options,'hasResult')?options.hasResult:sliderHasResult();
      const slider=elements.slider;
      if(slider){
        const sanitized=(Math.round(state.sliderValue*1000)/1000).toString();
        if(slider.value!==sanitized){slider.value=sanitized;}
        slider.disabled=!hasResult;
      }
      if(elements.afterWrapper){
        const appliedValue=hasResult?state.sliderValue:0;
        const clampedReveal=Math.max(0,Math.min(100,appliedValue));
        const sliderPercent=clampedReveal.toFixed(3).replace(/\.?0+$/,'')+'%';
        if(elements.beforeAfter){
          elements.beforeAfter.style.setProperty('--nr-slider',sliderPercent);
        }
        elements.afterWrapper.style.setProperty('--nr-slider',sliderPercent);
        elements.afterWrapper.style.visibility=hasResult?'visible':'hidden';
        if(supportsClipPath){
          elements.afterWrapper.style.removeProperty('width');
        }else{
          elements.afterWrapper.style.width=sliderPercent;
        }
      }
      if(elements.sliderIndicator){
        const indicatorPosition=hasResult?state.sliderValue:50;
        elements.sliderIndicator.style.left=indicatorPosition+'%';
      }
      if(elements.beforeAfter){
        elements.beforeAfter.classList.toggle('nr-before-after--ready',hasResult);
        elements.beforeAfter.classList.toggle('nr-before-after--dragging',state.sliderDragActive&&hasResult);
      }
    }
    function setSliderValue(value,options={}){
      const next=normalizeSliderValue(value);
      if(!options.force&&Math.abs(next-state.sliderValue)<0.001)return state.sliderValue;
      state.sliderValue=next;
      syncSliderUI();
      return state.sliderValue;
    }
    function updateSliderFromPointer(event){
      if(!elements.beforeAfter)return;
      const rect=elements.beforeAfter.getBoundingClientRect();
      if(!rect.width)return;
      const raw=((event.clientX-rect.left)/rect.width)*100;
      setSliderValue(raw,{force:true});
    }
    function handleSliderPointerDown(event){
      if(!sliderHasResult())return;
      if(!event.isPrimary)return;
      if(event.pointerType==='mouse'&&event.button!==0)return;
      event.preventDefault();
      const wrapper=elements.beforeAfter;
      if(!wrapper)return;
      state.sliderDragActive=true;
      state.sliderDragPointerId=event.pointerId;
      if(typeof wrapper.setPointerCapture==='function'){
        try{wrapper.setPointerCapture(event.pointerId);}catch(error){}
      }
      if(elements.slider&&typeof elements.slider.focus==='function'){
        try{elements.slider.focus({preventScroll:true});}catch(error){}
      }
      updateSliderFromPointer(event);
      syncSliderUI();
    }
    function handleSliderPointerMove(event){
      if(!state.sliderDragActive)return;
      if(state.sliderDragPointerId!==event.pointerId)return;
      event.preventDefault();
      updateSliderFromPointer(event);
    }
    function handleSliderPointerUp(event){
      if(state.sliderDragPointerId===null)return;
      if(event.pointerId!==state.sliderDragPointerId)return;
      event.preventDefault();
      releaseSliderPointerCapture(event.pointerId);
    }
    function setState(patch, renderOptions = {}){Object.assign(state,patch);render(renderOptions);}
    function updateCustom(patch, renderOptions = {}){setState({custom:Object.assign({},state.custom,patch)}, renderOptions);}
    function updateIteration(patch, renderOptions = {}){setState({iteration:Object.assign({},state.iteration,patch)}, renderOptions);}
    function findMaterial(id){return id?state.materials.find(material=>material.id===id)||null:null;}
    function resetProcessing(){
      releaseSliderPointerCapture();
      setState({
        processedImage:'',
        processedUrl:'',
        sliderValue:50,
        iteration:Object.assign({},state.iteration,{stage:'initial',extraPrompt:'',usingGeneratedAsBase:false})
      });
    }
    function onRoomChange(event){
      const file = event.target.files[0];
      if (!file) return;
      if (!config.allowedMimeTypes.includes(file.type)) {
        alert('Unsupported file type. Use JPEG, PNG, or WEBP.');
        event.target.value = '';
        return;
      }
      if (file.size > config.maxUploadBytes) {
        alert('File exceeds 10MB limit.');
        event.target.value = '';
        return;
      }
      const reader = new FileReader();
      reader.onload = () => {
        const nextState = {
          roomFile: file,
          roomPreview: reader.result,
          originalRoomFile: file,
          originalRoomPreview: reader.result,
          iteration: { stage: 'initial', extraPrompt: '', usingGeneratedAsBase: false }
        };
        setState(nextState);
      };
      reader.readAsDataURL(file);
      resetProcessing();
    }
    function addInspirationFiles(files){
      if (!files || !files.length) return;
      const maxImages = config.maxInspirationImages || 3;
      const reserved = state.presetInspiration ? 1 : 0;
      const remaining = Math.max(0, maxImages - reserved - state.inspiration.length);
      if (!remaining) {
        alert('Maximum inspiration images reached. Remove one before adding more.');
        return;
      }
      files.slice(0, remaining).forEach(file => {
        if (!config.allowedMimeTypes.includes(file.type)) {
          alert('Unsupported inspiration image type. Use JPEG, PNG, or WEBP.');
          return;
        }
        if (file.size > config.maxUploadBytes) {
          alert('Inspiration image exceeds 10MB limit.');
          return;
        }
        const reader = new FileReader();
        reader.onload = () => {
          const entry = {
            id: 'insp-' + Date.now().toString(36) + Math.random().toString(16).slice(2),
            file,
            preview: reader.result
          };
          setState({ inspiration: state.inspiration.concat(entry) }, { skipPresets: true });
        };
        reader.readAsDataURL(file);
      });
    }
    function onInspirationInput(event){
      const files = Array.from(event.target.files || []);
      addInspirationFiles(files);
      event.target.value = '';
    }
    function removeInspiration(id){
      setState({ inspiration: state.inspiration.filter(item => item.id !== id) }, { skipPresets: true });
    }
    function clearPresetInspiration(renderOptions = {}){
      if (!state.presetInspiration) return;
      setState({ presetInspiration: null }, renderOptions);
    }
    function trimUserInspirationForPreset(maxUserEntries){
      if (state.inspiration.length <= maxUserEntries) {
        return;
      }
      const trimmed = maxUserEntries > 0 ? state.inspiration.slice(-maxUserEntries) : [];
      setState({ inspiration: trimmed }, { skipPresets: true });
    }
    async function setPresetInspiration(preset){
      if (!preset || !preset.thumbnail) {
        clearPresetInspiration({ skipPresets: true });
        return;
      }
      try {
        const response = await fetch(preset.thumbnail, { credentials: 'omit' });
        if (!response.ok) {
          throw new Error('Failed to load preset inspiration image.');
        }
        const blob = await response.blob();
        const mimeType = blob.type || 'image/png';
        const extension = mimeType.split('/')[1] || 'png';
        const fileName = `preset-${preset.id || 'inspiration'}.${extension}`;
        const file = new File([blob], fileName, { type: mimeType });
        const reader = new FileReader();
        reader.onload = () => {
          if (!state.selectedSample || state.selectedSample.id !== preset.id) {
            return;
          }
          const entry = {
            id: 'preset-inspiration',
            file,
            preview: reader.result,
            locked: true,
            title: preset.title || preset.name || 'Preset inspiration'
          };
          const maxImages = config.maxInspirationImages || 3;
          const maxUserEntries = Math.max(0, maxImages - 1);
          trimUserInspirationForPreset(maxUserEntries);
          setState({ presetInspiration: entry }, { skipPresets: true });
        };
        reader.readAsDataURL(file);
      } catch (error) {
        console.error(error);
        clearPresetInspiration({ skipPresets: true });
      }
    }
    function selectPreset(preset){
      const normalized = Object.assign({
        id: '',
        name: '',
        prompt: '',
        materialId: '',
        materialName: '',
        dimension: '',
        style: '',
        scope: '',
        materialTypes: []
      }, preset || {});
      setState({ selectedSample: normalized, error: '', customIsOpen: normalized.id === 'custom' });
      if (normalized.id === 'custom') {
        clearPresetInspiration({ skipPresets: true });
      } else {
        setPresetInspiration(normalized);
      }
      resetProcessing();
    }
    function buildPresetGrid(){
      const grid = createEl('div', { class: 'nr-preset-grid' });
      if (state.presets.length) {
        state.presets.forEach(preset => {
          const metaText = preset.scope ? preset.scope : (preset.style || '');
          const card = createEl('button', { class: 'nr-card', type: 'button' }, [
            preset.thumbnail ? createEl('img', { src: preset.thumbnail, alt: preset.title }) : null,
            createEl('div', { class: 'nr-card-body' }, [
              createEl('strong', {}, preset.title),
              metaText ? createEl('span', { class: 'nr-card-meta' }, metaText) : null,
            ])
          ]);
          card.addEventListener('click', () => selectPreset({
            id: preset.id,
            name: preset.title,
            prompt: preset.description || '',
            dimension: preset.dimension || '',
            style: preset.style || '',
            scope: preset.scope || '',
            materialTypes: Array.isArray(preset.materialTypes) ? preset.materialTypes : []
          }));
          if (state.selectedSample && state.selectedSample.id === preset.id) {
            card.classList.add('nr-card-active');
          }
          grid.appendChild(card);
        });
      }
      grid.appendChild(createCustomCard());
      return grid;
    }
    function createCustomCard(options = {}){
      const standalone = Boolean(options.standalone);
      const wrapper = createEl('div', { class: standalone ? 'nr-card-panel nr-custom-panel' : 'nr-card-custom' });
      elements.materialTypeInputs = [];
      const body = createEl('div', { class: 'nr-custom-body' });
      if (standalone) {
        wrapper.appendChild(createEl('h3', {}, 'Custom Renovation'));
      }
      const header = standalone ? null : createEl('button', { class: 'nr-card', type: 'button' }, [
        createEl('div', { class: 'nr-card-body' }, [
          createEl('div', {}, [
            createEl('strong', {}, 'Custom Renovation ✨'),
            createEl('span', { class: 'nr-card-meta' }, 'Choose materials and define exactly what should change'),
          ]),
          createEl('span', { class: 'nr-arrow' })
        ])
      ]);
      const materials = state.materials;
      const selectedMaterial = findMaterial(state.custom.materialId);
      if (!materials.length) {
        body.appendChild(createEl('p', { class: 'nr-hint' }, 'Add materials under Nano-Renos -> Material Library to unlock guided options.'));
      }

      let materialSection = null;
      if (materials.length) {
        const materialSelect = createEl('select', { class: 'nr-input' });
        materialSelect.appendChild(createEl('option', { value: '' }, 'Select material (optional)'));
        materials.forEach(material => materialSelect.appendChild(createEl('option', { value: material.id }, material.name)));
        materialSelect.value = state.custom.materialId;
        materialSelect.addEventListener('change', event => {
          const id = event.target.value;
          const material = findMaterial(id);
          const inferredTypes = material && Array.isArray(material.types)
            ? material.types.map(entry => entry.name).filter(Boolean)
            : [];
          updateCustom({
            materialId: id,
            materialName: material ? material.name : '',
            dimension: '',
            customDimension: '',
            customDimensionMode: material ? (material.dimensions || []).length === 0 : false,
            style: '',
            materialTypes: inferredTypes
          }, { skipPresets: true });
          if (elements.dimensionSelect) {
            elements.dimensionSelect.innerHTML = '';
            elements.dimensionSelect.appendChild(createEl('option', { value: '' }, 'Select dimensions'));
            if (material && material.dimensions.length > 0) {
              material.dimensions.forEach(dimension => elements.dimensionSelect.appendChild(createEl('option', { value: dimension }, dimension)));
              elements.dimensionSelect.appendChild(createEl('option', { value: '__custom__' }, 'Custom size...'));
              elements.dimensionSelect.parentElement.parentElement.style.display = 'block';
            } else {
              elements.dimensionSelect.parentElement.parentElement.style.display = 'none';
            }
            elements.dimensionSelect.value = state.custom.customDimensionMode ? '__custom__' : state.custom.dimension;
          }
          if (elements.styleSelect) {
            elements.styleSelect.innerHTML = '';
            elements.styleSelect.appendChild(createEl('option', { value: '' }, 'Select style'));
            if (material && material.styles.length > 0) {
              material.styles.forEach(style => elements.styleSelect.appendChild(createEl('option', { value: style }, style)));
              elements.styleSelect.parentElement.parentElement.style.display = 'block';
            } else {
              elements.styleSelect.parentElement.parentElement.style.display = 'none';
            }
            elements.styleSelect.value = state.custom.style;
          }
          if (elements.dimensionCustomWrapper) {
            const hasDimensions = material && material.dimensions.length > 0;
            const customDimensionVisible = !hasDimensions || state.custom.customDimensionMode;
            elements.dimensionCustomWrapper.style.display = customDimensionVisible ? 'block' : 'none';
          }
          elements.materialTypeInputs.forEach(input => {
            input.checked = inferredTypes.includes(input.value);
          });
        });
        materialSection = buildField('Material (optional)', materialSelect);
      } else {
        elements.materialTypeInputs = [];
      }

      const typeOptions = state.materialTypes || [];
      let typeSection = null;
      elements.materialTypeInputs = [];
      if (typeOptions.length) {
        const list = createEl('div', { class: 'nr-material-types' });
        typeOptions.forEach(type => {
          const id = 'nr-type-' + type.slug;
          const typeName = type.name;
          const isChecked = state.custom.materialTypes.includes(typeName);
          const input = createEl('input', { type: 'checkbox', id, value: typeName, checked: isChecked });
          input.addEventListener('change', event => {
            const checked = event.target.checked;
            const labelValue = event.target.value;
            let next = state.custom.materialTypes.filter(item => item !== labelValue);
            if (checked) {
              next = next.concat(labelValue);
            }
            updateCustom({ materialTypes: next }, { skipPresets: true });
          });
          elements.materialTypeInputs.push(input);
          const label = createEl('label', { class: 'nr-type-chip', htmlFor: id }, typeName);
          const wrapperChip = createEl('span', { class: 'nr-type-option' }, [input, label]);
          list.appendChild(wrapperChip);
        });
        typeSection = buildField('Material tags (optional)', list);
      }

      const dimensionSelect = createEl('select', { class: 'nr-input' });
      dimensionSelect.appendChild(createEl('option', { value: '' }, 'Select dimensions'));
      if (selectedMaterial && selectedMaterial.dimensions.length > 0) {
        selectedMaterial.dimensions.forEach(dimension => dimensionSelect.appendChild(createEl('option', { value: dimension }, dimension)));
        dimensionSelect.appendChild(createEl('option', { value: '__custom__' }, 'Custom size...'));
      }
      dimensionSelect.value = state.custom.customDimensionMode ? '__custom__' : state.custom.dimension;
      dimensionSelect.addEventListener('change', event => {
        const value = event.target.value;
        if (value === '__custom__') {
          updateCustom({ dimension: '', customDimensionMode: true, customDimension: state.custom.customDimension }, { skipPresets: true });
        } else if (value === '') {
          updateCustom({ dimension: '', customDimensionMode: false, customDimension: '' }, { skipPresets: true });
        } else {
          updateCustom({ dimension: value, customDimensionMode: false, customDimension: '' }, { skipPresets: true });
        }
      });
      elements.dimensionSelect = dimensionSelect;

      const hasDimensions = selectedMaterial && selectedMaterial.dimensions.length > 0;
      const customDimensionVisible = !hasDimensions || state.custom.customDimensionMode;
      const dimensionPlaceholder = hasDimensions ? 'Enter custom size (e.g., 6 in x 48 in)' : 'Enter dimensions (e.g., 6 in x 48 in)';
      const dimensionCustomInput = createEl('input', { class: 'nr-input', placeholder: dimensionPlaceholder, value: state.custom.customDimension });
      dimensionCustomInput.addEventListener('input', event => { updateCustom({ customDimension: event.target.value }, { skipPresets: true }); });
      const dimensionCustomWrapper = createEl('div', { class: 'nr-custom-dimension', style: customDimensionVisible ? '' : 'display:none;' }, [dimensionCustomInput]);
      if (hasDimensions) {
        dimensionCustomWrapper.appendChild(createEl('span', { class: 'nr-hint' }, 'Choose "Custom size..." to type your own.'));
      }
      elements.dimensionCustomWrapper = dimensionCustomWrapper;
      const dimensionSection = buildField('Dimensions (optional)', [dimensionSelect, dimensionCustomWrapper]);
      dimensionSection.style.display = hasDimensions ? 'block' : 'none';

      const styleSelect = createEl('select', { class: 'nr-input' });
      styleSelect.appendChild(createEl('option', { value: '' }, 'Select style'));
      if (selectedMaterial && selectedMaterial.styles.length > 0) {
        selectedMaterial.styles.forEach(style => styleSelect.appendChild(createEl('option', { value: style }, style)));
      }
      styleSelect.value = state.custom.style;
      styleSelect.addEventListener('change', event => updateCustom({ style: event.target.value }, { skipPresets: true }));
      elements.styleSelect = styleSelect;
      const styleSection = buildField('Style (optional)', styleSelect);
      styleSection.style.display = (selectedMaterial && selectedMaterial.styles.length > 0) ? 'block' : 'none';

      const scopeInput = createEl('input', { class: 'nr-input', placeholder: 'List surfaces to update (e.g., cabinets, floors, backsplash)', value: state.custom.scope });
      scopeInput.addEventListener('input', event => updateCustom({ scope: event.target.value }, { skipPresets: true }));
      const scopeSection = buildField('Areas to update', scopeInput, 'nr-custom-field-full');

      const promptInput = createEl('textarea', { class: 'nr-input', rows: 4, placeholder: 'Describe the renovation vision (max 300 characters)', value: state.custom.prompt });
      promptInput.maxLength = 300;
      promptInput.addEventListener('input', event => { updateCustom({ prompt: event.target.value }, { skipPresets: true }); });
      const promptSection = buildField('Renovation goals', promptInput, 'nr-custom-field-full');

      const actions = createEl('div', { class: 'nr-custom-actions nr-custom-field nr-custom-field-full' });
      const useButton = createEl('button', { class: 'nr-button', type: 'button' }, 'Use Custom Selection');
      useButton.addEventListener('click', () => {
        const material = findMaterial(state.custom.materialId);
        const dimensionValue = (state.custom.customDimensionMode || !(material && material.dimensions.length))
          ? (state.custom.customDimension || '').trim()
          : (state.custom.dimension || '').trim();
        const promptText = (state.custom.prompt || '').trim();
        const scopeText = (state.custom.scope || '').trim();
        if (!material && !promptText && !scopeText) {
          setState({ error: 'Add a material, surface, or renovation description before generating.' });
          return;
        }
        if (promptText.length > 300) {
          setState({ error: 'Please shorten the renovation goals (max 300 characters).' });
          return;
        }
        const detailParts = [];
        if (material) detailParts.push('Material: ' + material.name);
        if (dimensionValue) detailParts.push('Dimensions: ' + dimensionValue);
        if (state.custom.style) detailParts.push('Style: ' + state.custom.style);
        if (scopeText) detailParts.push('Scope: ' + scopeText);
        const composedDetails = detailParts.join('; ');
        const finalPromptPieces = [];
        if (composedDetails) finalPromptPieces.push(composedDetails);
        if (promptText) finalPromptPieces.push(promptText);
        const composedPrompt = finalPromptPieces.join('. ');
        selectPreset({
          id: 'custom',
          name: 'Custom Renovation',
          prompt: composedPrompt,
          materialId: state.custom.materialId,
          materialName: material ? material.name : '',
          dimension: dimensionValue,
          style: state.custom.style,
          scope: scopeText,
          materialTypes: state.custom.materialTypes.slice()
        });
      });
      const resetButton = createEl('button', { class: 'nr-button-secondary', type: 'button' }, 'Clear fields');
      resetButton.addEventListener('click', () => {
        setState({
          custom: {
            materialId: '',
            materialName: '',
            dimension: '',
            customDimension: '',
            customDimensionMode: false,
            style: '',
            prompt: '',
            scope: '',
            materialTypes: []
          }
        });
      });
      actions.appendChild(useButton);
      actions.appendChild(resetButton);

      if (materialSection) {
        body.appendChild(materialSection);
      }
      if (typeSection) body.appendChild(typeSection);
      body.appendChild(dimensionSection);
      body.appendChild(styleSection);
      body.appendChild(scopeSection);
      body.appendChild(promptSection);
      body.appendChild(actions);
      if (standalone) {
        wrapper.appendChild(body);
        return wrapper;
      }
      header.addEventListener('click', () => {
        setState({ customIsOpen: !state.customIsOpen });
      });
      if (state.customIsOpen) {
        wrapper.classList.add('nr-custom-open');
      }
      if (state.selectedSample && state.selectedSample.id === 'custom') {
        wrapper.classList.add('nr-card-active');
      }
      wrapper.appendChild(header);
      wrapper.appendChild(body);
      return wrapper;
    }
    function buildIterationSidebar(){
      const card = createEl('div', { class: 'nr-card-panel nr-iteration-panel' });
      card.appendChild(createEl('h3', {}, 'Refine this concept'));
      const messageText = sliderHasResult()
        ? config.strings.iterationReady
        : (state.iteration.usingGeneratedAsBase ? config.strings.iterationUsingResult : '');
      if (messageText) {
        card.appendChild(createEl('p', { class: 'nr-iteration-message' }, messageText));
      }
      const notes = createEl('textarea', {
        class: 'nr-input nr-iteration-notes',
        rows: 3,
        placeholder: 'Add notes for the next iteration (optional)',
        value: state.iteration.extraPrompt
      });
      notes.maxLength = 320;
      notes.disabled = state.loading;
      notes.addEventListener('input', event => updateIteration({ extraPrompt: event.target.value }, { skipPresets: true }));
      card.appendChild(notes);
      const actions = createEl('div', { class: 'nr-iteration-actions' });
      const iterateBtn = createEl('button', { class: 'nr-button-primary', type: 'button' }, config.strings.iterateAction);
      iterateBtn.disabled = state.loading || (!sliderHasResult() && !state.iteration.usingGeneratedAsBase);
      iterateBtn.addEventListener('click', applyIteration);
      const startOverBtn = createEl('button', { class: 'nr-button-secondary', type: 'button' }, config.strings.startOver || 'Start Over');
      startOverBtn.disabled = state.loading;
      startOverBtn.addEventListener('click', startOverWorkflow);
      actions.appendChild(iterateBtn);
      actions.appendChild(startOverBtn);
      if (state.originalRoomFile && state.iteration.usingGeneratedAsBase) {
        const revertBtn = createEl('button', { class: 'nr-button', type: 'button' }, config.strings.iterationRevert);
        revertBtn.disabled = state.loading;
        revertBtn.addEventListener('click', revertToOriginalRoom);
        actions.appendChild(revertBtn);
      }
      card.appendChild(actions);
      return card;
    }
    function renderPresets(){
      if (!elements.presetArea) return;
      elements.presetArea.innerHTML = '';
      if (state.iteration.stage === 'refine') {
        elements.presetArea.appendChild(buildIterationSidebar());
        return;
      }
      if (!state.presets.length) {
        elements.presetArea.appendChild(createCustomCard({ standalone: true }));
        return;
      }
      elements.presetArea.appendChild(buildPresetGrid());
    }
    function renderPreviews(){
      const beforeImg = elements.beforeImage;
      const afterImg = elements.afterImage;
      if (state.roomPreview) {
        beforeImg.src = state.roomPreview;
        beforeImg.alt = 'Uploaded room image';
        if(beforeImg.complete&&beforeImg.naturalWidth){applyAspectFromImage(beforeImg);}
      } else {
        beforeImg.removeAttribute('src');
        beforeImg.alt = '';
        resetAspectRatio();
      }
      const hasResult = sliderHasResult();
      if (hasResult) {
        const processedSrc = state.processedUrl || state.processedImage;
        if (processedSrc) {
          const currentSrc = afterImg.getAttribute('src');
          if (currentSrc !== processedSrc) {
            afterImg.src = processedSrc;
          }
          afterImg.style.visibility = 'visible';
        } else {
          afterImg.removeAttribute('src');
          afterImg.style.visibility = 'hidden';
        }
        afterImg.alt = 'Processed renovation image';
      } else {
        afterImg.removeAttribute('src');
        afterImg.style.visibility = 'hidden';
        afterImg.alt = '';
        releaseSliderPointerCapture(undefined,{skipSync:true});
      }
      syncSliderUI({hasResult});
    }
    function renderInspirationGallery(){
      if (!elements.inspirationList) return;
      elements.inspirationList.innerHTML = '';
      const emptyMessage = 'Add up to ' + (config.maxInspirationImages || 3) + ' inspiration images to lock in colors, finishes, or layouts.';
      const presetEntry = state.presetInspiration;
      if (!presetEntry && !state.inspiration.length) {
        elements.inspirationList.appendChild(createEl('p', { class: 'nr-hint' }, emptyMessage));
        return;
      }
      if (presetEntry) {
        const presetThumb = createEl('div', { class: 'nr-inspiration-thumb nr-inspiration-thumb--locked' }, [
          createEl('img', { src: presetEntry.preview, alt: presetEntry.title || 'Preset inspiration image' }),
          createEl('span', { class: 'nr-inspiration-lock' }, 'Preset')
        ]);
        elements.inspirationList.appendChild(presetThumb);
      }
      if (!state.inspiration.length) {
        elements.inspirationList.appendChild(createEl('p', { class: 'nr-hint' }, emptyMessage));
        return;
      }
      state.inspiration.forEach(item => {
        const preview = createEl('div', { class: 'nr-inspiration-thumb' }, [
          createEl('img', { src: item.preview, alt: 'Inspiration preview' }),
          createEl('button', { class: 'nr-inspiration-remove', type: 'button', title: 'Remove inspiration' }, '×')
        ]);
        preview.querySelector('button').addEventListener('click', () => removeInspiration(item.id));
        elements.inspirationList.appendChild(preview);
      });
    }
    function dataUrlToFile(dataUrl, filename){
      if (!dataUrl.startsWith('data:')) return null;
      const arr = dataUrl.split(',');
      if (arr.length < 2) return null;
      const mimeMatch = arr[0].match(/:(.*?);/);
      const mime = mimeMatch ? mimeMatch[1] : 'image/png';
      const binary = atob(arr[1]);
      const n = binary.length;
      const u8arr = new Uint8Array(n);
      for (let i = 0; i < n; i++) {
        u8arr[i] = binary.charCodeAt(i);
      }
      return new File([u8arr], filename, { type: mime });
    }
    async function resultToFile(){
      if (state.processedImage) {
        return dataUrlToFile(state.processedImage, 'nano-renos-iteration.png');
      }
      if (state.processedUrl) {
        const response = await fetch(state.processedUrl);
        if (!response.ok) {
          throw new Error('Unable to load processed image for iteration.');
        }
        const blob = await response.blob();
        return new File([blob], 'nano-renos-iteration.png', { type: blob.type || 'image/png' });
      }
      return null;
    }
    async function useResultAsBase(){
      if (state.loading || !sliderHasResult()) {
        return;
      }
      try {
        const file = await resultToFile();
        if (!file) {
          throw new Error('Unable to prepare refined base image.');
        }
        const preview = state.processedImage || state.processedUrl;
        releaseSliderPointerCapture();
        setState({
          roomFile: file,
          roomPreview: preview,
          processedImage: '',
          processedUrl: '',
          sliderValue: 50,
          iteration: { stage: 'refine', extraPrompt: state.iteration.extraPrompt, usingGeneratedAsBase: true }
        });
      } catch (error) {
        console.error(error);
        setState({ error: 'Could not reuse the generated image automatically. Please download it and upload manually as the room photo.' });
      }
    }
    function revertToOriginalRoom(){
      if (!state.originalRoomFile || !state.originalRoomPreview) {
        return;
      }
      releaseSliderPointerCapture();
      setState({
        roomFile: state.originalRoomFile,
        roomPreview: state.originalRoomPreview,
        processedImage: '',
        processedUrl: '',
        sliderValue: 50,
        iteration: { stage: 'initial', extraPrompt: '', usingGeneratedAsBase: false }
      });
    }
    async function applyIteration(){
      if (state.loading) {
        return;
      }
      if (state.error) {
        setState({ error: '' }, { skipPresets: true });
      }
      if (!state.roomFile) {
        setState({ error: 'Upload a room image before generating.' });
        return;
      }
      if (!sliderHasResult() && !state.iteration.usingGeneratedAsBase) {
        setState({ error: 'Generate a concept before iterating.' });
        return;
      }
      if (!state.iteration.usingGeneratedAsBase) {
        await useResultAsBase();
        if (!state.iteration.usingGeneratedAsBase) {
          return;
        }
      }
      onGenerate();
    }
    function startOverWorkflow(){
      if (state.loading) {
        return;
      }
      releaseSliderPointerCapture();
      const initialCustom = {
        materialId: '',
        materialName: '',
        dimension: '',
        customDimension: '',
        customDimensionMode: false,
        style: '',
        prompt: '',
        scope: '',
        materialTypes: []
      };
      const updates = {
        selectedSample: null,
        custom: initialCustom,
        inspiration: [],
        presetInspiration: null,
        processedImage: '',
        processedUrl: '',
        sliderValue: 50,
        iteration: { stage: 'initial', extraPrompt: '', usingGeneratedAsBase: false },
        customIsOpen: false,
        error: ''
      };
      if (state.originalRoomFile && state.originalRoomPreview) {
        updates.roomFile = state.originalRoomFile;
        updates.roomPreview = state.originalRoomPreview;
      }
      setState(updates);
      if (elements.inspirationInput) {
        elements.inspirationInput.value = '';
      }
    }
    function renderStatus(){
      elements.errorBox.textContent = state.error || '';
      elements.errorBox.style.display = state.error ? 'block' : 'none';
      if (state.loading) {
        elements.overlay.classList.add('nr-overlay-visible');
        elements.generateBtn.classList.add('nr-loading');
      } else {
        elements.overlay.classList.remove('nr-overlay-visible');
        elements.generateBtn.classList.remove('nr-loading');
      }
      elements.generateBtn.disabled = state.loading || !state.roomFile;
      const hasResult = Boolean(state.processedImage || state.processedUrl);
      if (elements.downloadBtn) {
        elements.downloadBtn.style.display = hasResult ? 'inline-flex' : 'none';
        if (!hasResult) {
          elements.downloadBtn.removeAttribute('href');
        }
      }
      if (elements.shareBtn) {
        elements.shareBtn.style.display = hasResult ? 'inline-flex' : 'none';
        elements.shareBtn.disabled = !hasResult || state.loading;
      }
    }
    function render(options = {}){
      if (!options.skipPresets) {
        renderPresets();
      }
      renderPreviews();
      renderInspirationGallery();
      renderStatus();
      const defaultLabel = state.iteration.stage === 'refine' ? config.strings.iterateAction : config.strings.generateAction;
      elements.generateBtn.textContent = state.loading ? config.strings.processing : defaultLabel;
    }
    function buildLayout(){
      container.innerHTML = '';
      container.classList.add('nr-shell');
      const grid = createEl('div', { class: 'nr-grid' });
      const main = createEl('section', { class: 'nr-main' });
      const sidebar = createEl('aside', { class: 'nr-sidebar' });
      const uploadSection = createEl('div', { class: 'nr-card-panel' }, [
        createEl('h2', {}, config.strings.uploadPrompt),
        (() => {
          const label = createEl('label', { class: 'nr-upload' });
          const input = createEl('input', { type: 'file', accept: config.allowedMimeTypes.join(','), class: 'nr-input-file' });
          elements.roomInput = input;
          input.addEventListener('change', onRoomChange);
          label.appendChild(input);
          label.appendChild(createEl('span', { class: 'nr-upload-hint' }, 'JPEG, PNG, or WEBP up to 10MB.'));
          return label;
        })(),
        createEl('div', { class: 'nr-result' }, [
          (() => {
            const wrapper = createEl('div', { class: 'nr-before-after' });
            wrapper.addEventListener('pointerdown', handleSliderPointerDown);
            wrapper.addEventListener('pointermove', handleSliderPointerMove);
            wrapper.addEventListener('pointerup', handleSliderPointerUp);
            wrapper.addEventListener('pointercancel', handleSliderPointerUp);
            wrapper.addEventListener('pointerleave', handleSliderPointerUp);
            const before = createEl('img', { class: 'nr-image-before', alt: '' });
            before.addEventListener('load',()=>{applyAspectFromImage(before);});
            const afterWrap = createEl('div', { class: 'nr-after-wrap' });
            const after = createEl('img', { class: 'nr-image-after', alt: '' });
            const indicator = createEl('div', { class: 'nr-slider-handle', ariaHidden: 'true' }, createEl('div', { class: 'nr-slider-handle-line' }));
            const slider = createEl('input', { type: 'range', min: 0, max: 100, step: 0.1, value: state.sliderValue, class: 'nr-slider', disabled: true, ariaLabel: 'Adjust renovation overlay' });
            slider.addEventListener('input', () => {
              setSliderValue(slider.value);
            });
            elements.beforeImage = before;
            elements.afterImage = after;
            elements.afterWrapper = afterWrap;
            elements.beforeAfter = wrapper;
            elements.sliderIndicator = indicator;
            elements.slider = slider;
            afterWrap.appendChild(after);
            wrapper.appendChild(before);
            wrapper.appendChild(afterWrap);
            wrapper.appendChild(indicator);
            wrapper.appendChild(slider);
            return wrapper;
          })(),
          (() => {
            const toolbar = createEl('div', { class: 'nr-toolbar' });
            const generate = createEl('button', { class: 'nr-button-primary', type: 'button' }, config.strings.generateAction);
            generate.addEventListener('click', onGenerate);
            elements.generateBtn = generate;
            const download = createEl('a', { class: 'nr-button-secondary', href: '#', download: 'nano-renos-result.png' }, 'Download');
            download.addEventListener('click', onDownload);
            elements.downloadBtn = download;
            const share = createEl('button', { class: 'nr-button', type: 'button' }, 'Share');
            share.addEventListener('click', onShare);
            elements.shareBtn = share;
            toolbar.appendChild(generate);
            toolbar.appendChild(download);
            toolbar.appendChild(share);
            return toolbar;
          })(),
          (() => {
            const box = createEl('div', { class: 'nr-error' });
            elements.errorBox = box;
            return box;
          })(),
        ])
      ]);
      const overlay = createEl('div', { class: 'nr-overlay' }, createEl('div', { class: 'nr-overlay-inner' }, [createSpinner(), createEl('span', { class: 'nr-loading-text' }, config.strings.processing)]));
      elements.overlay = overlay;
      uploadSection.appendChild(overlay);
      main.appendChild(uploadSection);
      sidebar.appendChild(createEl('h2', {}, config.strings.selectPrompt));
      const presetArea = createEl('div', { class: 'nr-presets' });
      elements.presetArea = presetArea;
      sidebar.appendChild(presetArea);
      const inspirationCard = createEl('div', { class: 'nr-card-panel nr-inspiration-card' }, [
        createEl('h3', {}, 'Inspiration images'),
        createEl('p', { class: 'nr-hint' }, 'Optional: upload reference photos to guide colors, materials, or mood (max ' + (config.maxInspirationImages || 3) + ').'),
        (() => {
          const input = createEl('input', { type: 'file', accept: config.allowedMimeTypes.join(','), multiple: true, class: 'nr-input-file' });
          input.addEventListener('change', onInspirationInput);
          elements.inspirationInput = input;
          return input;
        })(),
        (() => {
          const list = createEl('div', { class: 'nr-inspiration-list' });
          elements.inspirationList = list;
          return list;
        })()
      ]);
      sidebar.appendChild(inspirationCard);
      grid.appendChild(main);
      grid.appendChild(sidebar);
      container.appendChild(grid);
    }
    async function onGenerate(){
      if (!state.roomFile) {
        setState({ error: 'Upload a room image before generating.' });
        return;
      }
      if (!state.selectedSample) {
        setState({ error: 'Select a preset or configure a custom option.' });
        return;
      }
      if (state.iteration.stage === 'refine' && !state.iteration.usingGeneratedAsBase && sliderHasResult()) {
        await useResultAsBase();
      }
      const form = new FormData();
      form.append('roomImage', state.roomFile);
      const inspirationPayload = [];
      if (state.presetInspiration && state.presetInspiration.file) {
        inspirationPayload.push(state.presetInspiration);
      }
      state.inspiration.forEach(item => {
        inspirationPayload.push(item);
      });
      inspirationPayload.forEach(item => {
        if (item.file) {
          form.append('inspirationImages[]', item.file, item.file.name || 'inspiration.jpg');
        }
      });
      const samplePayload = Object.assign({}, state.selectedSample);
      if (!Array.isArray(samplePayload.materialTypes)) {
        samplePayload.materialTypes = [];
      }
      form.append('sample', JSON.stringify(samplePayload));
      form.append('iteration', JSON.stringify({
        stage: state.iteration.stage,
        extraPrompt: state.iteration.extraPrompt
      }));
      setState({ loading: true, error: '' });
      try {
        const res = await fetch(config.restUrl + 'process', {
          method: 'POST',
          headers: { 'X-WP-Nonce': config.restNonce },
          body: form
        });
        const data = await res.json();
        if (!res.ok) {
          throw new Error(data && data.message ? data.message : config.strings.errorGeneric);
        }
        const rawBase64 = typeof data.processed_base64 === 'string' ? data.processed_base64.trim() : '';
        const normalizedBase64 = rawBase64 ? (rawBase64.startsWith('data:') ? rawBase64 : 'data:image/png;base64,' + rawBase64) : '';
        const processedUrl = typeof data.processed_url === 'string' ? data.processed_url : '';
        setState({
          processedImage: normalizedBase64,
          processedUrl,
          loading: false,
          error: '',
          iteration: { stage: 'refine', extraPrompt: state.iteration.extraPrompt, usingGeneratedAsBase: false }
        });
        if (elements.downloadBtn) {
          const downloadHref = processedUrl || normalizedBase64;
          if (downloadHref) {
            elements.downloadBtn.href = downloadHref;
          } else {
            elements.downloadBtn.removeAttribute('href');
          }
        }
      } catch (err) {
        setState({ loading: false, error: err.message || config.strings.errorGeneric });
      }
    }
    function onDownload(event){
      if (!state.processedImage && !state.processedUrl) {
        event.preventDefault();
      }
    }
    async function onShare(){
      if (!state.processedImage && !state.processedUrl) return;
      const url = state.processedUrl || state.processedImage;
      const shareData = {
        title: 'Nano-Renos Result',
        text: 'Check out this renovation visualization from Nano-Renos.',
        url: state.processedUrl || undefined
      };
      if (navigator.share && state.processedUrl) {
        try {
          await navigator.share(shareData);
          return;
        } catch (err) {
          console.error(err);
        }
      }
      try {
        await navigator.clipboard.writeText(url);
        alert('Link copied to clipboard.');
      } catch (err) {
        console.error(err);
        alert('Copy failed. Use download instead.');
      }
    }
    buildLayout();
    render();
  }
  function init(){
    document.querySelectorAll('.nr-app').forEach(createApp);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
