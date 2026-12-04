import {useCallback,useEffect,useMemo,useState} from 'react';
import {BackHandler} from 'react-native';
import {TabRouter,TabActions,CommonActions} from '@react-navigation/routers';
import type {Tab} from '../types';
export function useAppNavigation(role?:string,identity?:string):[Tab,(tab:Tab)=>void]{
 const router=useMemo(()=>TabRouter({initialRouteName:'jobs',backBehavior:'history'}),[]);
 const options=useMemo(()=>({routeNames:role==='company_admin'?['jobs','drivers','vehicles','reports','finance']:role==='operator'?['jobs','drivers','vehicles']:['jobs'],routeParamList:{},routeGetIdList:{}}),[role]);
 const [state,setState]=useState(()=>router.getInitialState(options));
 useEffect(()=>setState(router.getInitialState(options)),[router,options,identity]);
 const navigate=useCallback((name:Tab)=>setState(s=>router.getRehydratedState(router.getStateForAction(s,TabActions.jumpTo(name),options)||s,options)),[router,options]);
 useEffect(()=>{const subscription=BackHandler.addEventListener('hardwareBackPress',()=>{const next=router.getStateForAction(state,CommonActions.goBack(),options);if(!next)return false;setState(router.getRehydratedState(next,options));return true;});return()=>subscription.remove();},[router,options,state]);
 return [(options.routeNames.includes(state.routes[state.index]?.name)?state.routes[state.index].name:'jobs') as Tab,navigate];
}
