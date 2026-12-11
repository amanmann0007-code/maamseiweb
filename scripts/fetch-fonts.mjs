// Fetch the official Google Fonts assets once; production visitors use local fonts.
import {writeFileSync,mkdirSync} from 'node:fs';
const dir=new URL('../public/assets/fonts/',import.meta.url);mkdirSync(dir,{recursive:true});
const families=[['DM Sans','dm-sans'],['Manrope','manrope']];let output='';
for(const [family,file] of families){
 const response=await fetch('https://fonts.googleapis.com/css2?family='+family.replace(/ /g,'+')+':wght@400..800&display=swap',{headers:{'User-Agent':'Mozilla/5.0 Chrome/120.0.0.0 Safari/537.36'}});if(!response.ok)throw new Error('Font stylesheet unavailable');const css=await response.text();const latin=css.split('/* latin */').at(-1);const match=latin.match(/url\((https:\/\/fonts.gstatic.com\/[^)]+)\)/);if(!match)throw new Error('Latin font asset missing');const asset=await fetch(match[1]);if(!asset.ok)throw new Error('Font asset unavailable');writeFileSync(new URL(file+'.woff2',dir),Buffer.from(await asset.arrayBuffer()));
 output+=`@font-face{font-family:'${family}';font-style:normal;font-weight:400 800;font-display:swap;src:url('/assets/fonts/${file}.woff2') format('woff2')}\n`;
}
writeFileSync(new URL('../public/assets/fonts.css',import.meta.url),output);console.log('Local font assets saved.');
