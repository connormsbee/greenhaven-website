(function(){
var el=document.getElementById('svc-map');if(!el)return;
var T=[["collegeville", "Collegeville", 40.1857, -75.4516], ["trappe", "Trappe", 40.199, -75.4763], ["schwenksville", "Schwenksville", 40.2562, -75.4638], ["skippack", "Skippack", 40.2229, -75.3988], ["harleysville", "Harleysville", 40.2793, -75.3871], ["souderton", "Souderton", 40.3118, -75.3252], ["lansdale", "Lansdale", 40.2415, -75.2838], ["royersford", "Royersford", 40.1843, -75.5382], ["limerick", "Limerick", 40.2309, -75.5221], ["phoenixville", "Phoenixville", 40.1304, -75.5149], ["audubon", "Audubon", 40.1309, -75.4318], ["eagleville", "Eagleville", 40.159, -75.4082], ["perkiomenville", "Perkiomenville", 40.3226, -75.4838], ["green-lane", "Green Lane", 40.3373, -75.4716], ["hatfield", "Hatfield", 40.2798, -75.2991], ["gilbertsville", "Gilbertsville", 40.3204, -75.6104], ["pottstown", "Pottstown", 40.2454, -75.6496], ["king-of-prussia", "King of Prussia", 40.0893, -75.3963], ["north-wales", "North Wales", 40.2112, -75.2782], ["pennsburg", "Pennsburg", 40.3912, -75.4921]];
function init(){var m=L.map(el,{scrollWheelZoom:false}).setView([40.215,-75.47],10);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:18,attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'}).addTo(m);
var P=[[40.418,-75.50],[40.405,-75.42],[40.36,-75.31],[40.32,-75.255],[40.27,-75.235],[40.205,-75.245],[40.135,-75.32],[40.078,-75.37],[40.076,-75.43],[40.10,-75.53],[40.17,-75.61],[40.235,-75.685],[40.30,-75.67],[40.36,-75.60],[40.405,-75.56]];
function sm(p){for(var k=0;k<3;k++){var q=[];for(var i=0;i<p.length;i++){var a=p[i],b=p[(i+1)%p.length];q.push([.75*a[0]+.25*b[0],.75*a[1]+.25*b[1]],[.25*a[0]+.75*b[0],.25*a[1]+.75*b[1]]);}p=q;}return p;}
var c=L.polygon(sm(P),{color:'#2f6d1f',weight:2,fillColor:'#4f9a2f',fillOpacity:.15}).addTo(m);
T.forEach(function(t){L.circleMarker([t[2],t[3]],{radius:6,color:'#fff',weight:2,fillColor:'#2f6d1f',fillOpacity:1}).addTo(m).bindTooltip(t[1]).on('click',function(){location.href='/landscaping-'+t[0]+'-pa/';});});
m.fitBounds(c.getBounds(),{padding:[10,10]});}
function load(){var l=document.createElement('link');l.rel='stylesheet';l.href='https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';document.head.appendChild(l);
var s=document.createElement('script');s.src='https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';s.onload=init;document.head.appendChild(s);}
if('IntersectionObserver' in window){var o=new IntersectionObserver(function(e){if(e[0].isIntersecting){o.disconnect();load();}},{rootMargin:'300px'});o.observe(el);}else load();
})();
