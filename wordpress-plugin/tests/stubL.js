window.__calls=[];
(function(){
function Layer(type,a,o){this.type=type;this.a=a;this.o=o;}
Layer.prototype.addTo=function(g){(g._items||(g._items=[])).push(this);this._map=g._map||g;return this};
Layer.prototype.bindPopup=function(fn){this._pop=fn;return this};
Layer.prototype.bindTooltip=function(){return this};
Layer.prototype.remove=function(){return this};
Layer.prototype.getLatLng=function(){return this.a};
Layer.prototype.openPopup=function(){var html=typeof this._pop==='function'?this._pop():this._pop;var el=document.createElement('div');el.className='leaflet-popup';el.innerHTML=html;document.getElementById('sig-tr-map').appendChild(el);window.__lastPopup=el;var m=window.__map;(m._h.popupopen||[]).forEach(function(f){f({popup:{getElement:function(){return el}}})});return this};
function Group(a){this._items=a||[]}
Group.prototype.addTo=function(m){this._map=m;return this};
Group.prototype.remove=function(){return this};
Group.prototype.clearLayers=function(){this._items=[]};
Group.prototype.eachLayer=function(f){this._items.forEach(f)};
function Map(){this._h={};window.__map=this}
['setView','fitBounds','invalidateSize','closePopup'].forEach(function(k){Map.prototype[k]=function(){__calls.push(k);return this}});
Map.prototype.getContainer=function(){return document.getElementById('sig-tr-map')};
Map.prototype.on=function(e,f){(this._h[e]||(this._h[e]=[])).push(f);return this};
window.L={map:function(){return new Map()},tileLayer:function(u){window.__lastTile=u;return {addTo:function(){}}},layerGroup:function(a){return new Group(a)},circle:function(a,o){return new Layer('circle',a,o)},
 polyline:function(a,o){window.__lines=(window.__lines||0)+1;window.__maxpts=Math.max(window.__maxpts||0,a.length);return new Layer('line',a,o)},circleMarker:function(a,o){return new Layer('marker',a,o)},latLngBounds:function(a){return a}};
})();
